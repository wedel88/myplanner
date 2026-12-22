import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../config/server_config.dart';

/// Beschreibt den Zustand der Anmeldung nach einer serverseitigen Prüfung.
enum AuthStatus { authenticated, unauthenticated, unavailable }

/// Zentraler Dienst für die Authentifizierung.
///
/// Verwaltet Anmeldung, Registrierung, Abmeldung, lokale Zugangsdaten
/// und die Überprüfung der aktuellen Anmeldung beim Backend.
class AuthService {
  // Maximale Wartezeit für reguläre Authentifizierungsanfragen.
  static const _timeout = Duration(seconds: 15);

  // ==========================================================
  // LOKALE ANMELDEDATEN
  // ==========================================================

  /// Speichert das vom Backend ausgestellte Zugangstoken.
  ///
  /// SharedPreferences ist eine Übergangslösung und wird später
  /// durch eine plattformspezifisch sichere Speicherung ersetzt.
  static Future<void> saveToken(String token) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('auth_token', token);
  }

  /// Liest das lokal gespeicherte Zugangstoken.
  static Future<String?> getToken() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString('auth_token');
  }

  /// Entfernt sämtliche lokal gespeicherten Anmeldedaten.
  ///
  /// Diese Methode widerruft das Token nicht auf dem Server.
  static Future<void> deleteToken() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
    await prefs.remove('user_id');
  }

  /// Liefert die ID des aktuell angemeldeten Benutzers.
  ///
  /// Die ID dient ausschließlich der Darstellung im Frontend.
  /// Berechtigungen werden weiterhin im Backend geprüft.
  static Future<int?> getCurrentUserId() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getInt('user_id');
  }

  // ==========================================================
  // HTTP-HEADER UND SERVERANTWORTEN
  // ==========================================================

  /// Erstellt die Standard-Header für geschützte API-Anfragen.
  static Future<Map<String, String>> getHeaders() async {
    final token = await getToken();

    return {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
    };
  }

  /// Wandelt eine JSON-Serverantwort sicher in eine Map um.
  ///
  /// Ungültige Antworten, beispielsweise HTML-Fehlerseiten,
  /// werden abgefangen, damit die Anwendung nicht abstürzt.
  static Map<String, dynamic> _decodeResponse(http.Response response) {
    try {
      final data = jsonDecode(response.body);

      if (data is Map<String, dynamic>) {
        return data;
      }
    } catch (_) {
      // Die Serverantwort enthält kein gültiges JSON.
    }

    return {};
  }

  /// Ermittelt eine verständliche Fehlermeldung aus der API-Antwort.
  ///
  /// Berücksichtigt insbesondere Laravel-Validierungsfehler,
  /// Anfragebegrenzungen und serverseitige Störungen.
  static String getErrorMessage(
    http.Response response, {
    String fallback = 'Ein Fehler ist aufgetreten.',
  }) {
    // Das Backend hat zu viele Anfragen festgestellt.
    if (response.statusCode == 429) {
      return 'Zu viele Anfragen. Bitte versuche es später erneut.';
    }

    // Keine internen technischen Serverfehler anzeigen.
    if (response.statusCode >= 500) {
      return 'Der Server ist momentan nicht verfügbar.';
    }

    final data = _decodeResponse(response);
    final errors = data['errors'];

    // Erste Laravel-Validierungsmeldung auslesen.
    if (errors is Map && errors.isNotEmpty) {
      final firstError = errors.values.first;

      if (firstError is List && firstError.isNotEmpty) {
        return firstError.first.toString();
      }
    }

    final message = data['message'];

    return message is String ? message : fallback;
  }

  // ==========================================================
  // AUTHENTIFIZIERUNG BEIM APP-START
  // ==========================================================

  /// Überprüft, ob die lokal gespeicherte Anmeldung noch gültig ist.
  ///
  /// Unterscheidet zwischen ungültigen Zugangsdaten und einem
  /// vorübergehend nicht erreichbaren Server.
  static Future<AuthStatus> checkAuthentication() async {
    final token = await getToken();

    // Ohne Zugangstoken ist eine erneute Anmeldung erforderlich.
    if (token == null || token.isEmpty) {
      await deleteToken();
      return AuthStatus.unauthenticated;
    }

    try {
      // Das Backend prüft das Token über den geschützten Endpunkt.
      final response = await http
          .get(
            Uri.parse('$serverBaseUrl/api/me'),
            headers: {
              'Accept': 'application/json',
              'Authorization': 'Bearer $token',
            },
          )
          .timeout(_timeout);

      if (response.statusCode == 200) {
        final data = _decodeResponse(response);
        final userId = data['id'];

        // Nur eine gültige Benutzerantwort akzeptieren.
        if (userId is! int) {
          return AuthStatus.unavailable;
        }

        // Lokale Benutzer-ID mit dem Backend synchronisieren.
        final prefs = await SharedPreferences.getInstance();
        await prefs.setInt('user_id', userId);

        return AuthStatus.authenticated;
      }

      // Abgelaufene oder widerrufene Token lokal entfernen.
      if (response.statusCode == 401) {
        await deleteToken();
        return AuthStatus.unauthenticated;
      }

      // Andere Serverfehler führen nicht automatisch zur Abmeldung.
      return AuthStatus.unavailable;
    } catch (_) {
      // Bei Netzwerkproblemen bleiben die Zugangsdaten erhalten.
      return AuthStatus.unavailable;
    }
  }

  // ==========================================================
  // LOGIN
  // ==========================================================

  /// Meldet einen Benutzer beim Backend an und speichert
  /// das ausgestellte Zugangstoken sowie die Benutzer-ID.
  static Future<Map<String, dynamic>> login(
    String email,
    String password,
  ) async {
    try {
      final response = await http
          .post(
            Uri.parse('$serverBaseUrl/api/login'),
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
            },
            body: jsonEncode({
              'email': email.trim(),

              // Passwörter dürfen nicht durch trim() verändert werden.
              'password': password,
            }),
          )
          .timeout(_timeout);

      if (response.statusCode == 200) {
        final data = _decodeResponse(response);
        final token = data['access_token'];
        final user = data['user'];

        // Serverantwort vor dem Speichern der Zugangsdaten prüfen.
        if (token is! String ||
            token.isEmpty ||
            user is! Map ||
            user['id'] is! int) {
          return {'success': false, 'message': 'Ungültige Serverantwort.'};
        }

        // Zugangsdaten für nachfolgende API-Anfragen speichern.
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('auth_token', token);
        await prefs.setInt('user_id', user['id'] as int);

        return {'success': true, 'message': 'Login erfolgreich'};
      }

      // Fehlgeschlagene Anmeldung oder Anfragebegrenzung.
      return {
        'success': false,
        'message': getErrorMessage(
          response,
          fallback: 'Anmeldung fehlgeschlagen.',
        ),
      };
    } catch (_) {
      // Keine internen technischen Fehlerdetails anzeigen.
      return {'success': false, 'message': 'Anmeldung momentan nicht möglich.'};
    }
  }

  // ==========================================================
  // REGISTRIERUNG
  // ==========================================================

  /// Erstellt ein neues Benutzerkonto.
  ///
  /// Die Registrierung erzeugt bewusst kein Zugangstoken.
  /// Der Benutzer meldet sich anschließend regulär an.
  static Future<Map<String, dynamic>> register(
    String name,
    String email,
    String password,
  ) async {
    try {
      final response = await http
          .post(
            Uri.parse('$serverBaseUrl/api/register'),
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
            },
            body: jsonEncode({
              'name': name.trim(),
              'email': email.trim(),
              'password': password,

              // Wird für Laravels confirmed-Validierung benötigt.
              'password_confirmation': password,
            }),
          )
          .timeout(_timeout);

      if (response.statusCode == 201) {
        return {'success': true, 'message': 'Registrierung erfolgreich'};
      }

      return {'success': false, 'message': getErrorMessage(response)};
    } catch (_) {
      return {
        'success': false,
        'message': 'Registrierung momentan nicht möglich.',
      };
    }
  }

  // ==========================================================
  // LOGOUT
  // ==========================================================

  /// Meldet den Benutzer lokal ab und widerruft das aktuelle
  /// Zugangstoken auf dem Server.
  ///
  /// true: Serverseitige Abmeldung erfolgreich oder Token ungültig.
  /// false: Serverseitiger Widerruf konnte nicht bestätigt werden.
  static Future<bool> logout() async {
    // Token vor dem Löschen für die Logout-Anfrage sichern.
    final token = await getToken();

    // Lokale Abmeldung erfolgt unabhängig von der Erreichbarkeit
    // des Servers.
    await deleteToken();

    if (token == null || token.isEmpty) {
      return true;
    }

    try {
      final response = await http
          .post(
            Uri.parse('$serverBaseUrl/api/logout'),
            headers: {
              'Accept': 'application/json',
              'Authorization': 'Bearer $token',
            },
          )
          .timeout(const Duration(seconds: 5));

      // HTTP 401 bedeutet, dass das Token bereits ungültig ist.
      return response.statusCode == 200 || response.statusCode == 401;
    } catch (_) {
      // Lokale Abmeldung bleibt bestehen, der serverseitige
      // Widerruf konnte jedoch nicht bestätigt werden.
      return false;
    }
  }
}
