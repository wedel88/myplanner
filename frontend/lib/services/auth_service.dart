import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../main.dart';

class AuthService {
  static Future<void> saveToken(String token) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('auth_token', token);
  }

  static Future<String?> getToken() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString('auth_token');
  }

  static Future<void> deleteToken() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
  }

  static Future<Map<String, dynamic>> login(
    String email,
    String password,
  ) async {
    try {
      final response = await http.post(
        Uri.parse('$apiBaseUrl/login'),
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: jsonEncode({'email': email, 'password': password}),
      );

      final data = jsonDecode(response.body);

      if (response.statusCode == 200) {
        // Token speichern
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('auth_token', data['access_token']);
        await prefs.setInt('user_id', data['user']['id']);

        return {'success': true, 'message': 'Login erfolgreich'};
      } else {
        // Fehler vom Backend auslesen
        String errorMessage = 'Anmeldung fehlgeschlagen.';
        if (data['errors'] != null) {
          final errors = data['errors'] as Map<String, dynamic>;
          if (errors.isNotEmpty) {
            errorMessage = errors.values.first[0];
          }
        } else if (data['message'] != null) {
          errorMessage = data['message'];
        }
        return {'success': false, 'message': errorMessage};
      }
    } catch (e) {
      return {'success': false, 'message': 'Netzwerkfehler: $e'};
    }
  }

  static Future<void> logout() async {
    // Zuerst lokale Speicherwerte entfernen (garantiert schnellen Logout)
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
    await prefs.remove('user_id');

    // Optional im Hintergrund den Server informieren (ohne die UI zu blockieren)
    try {
      final token = await getToken();
      if (token != null) {
        http.post(
          Uri.parse('$apiBaseUrl/logout'),
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'Authorization': 'Bearer $token',
          },
        );
      }
    } catch (e) {
      print('Logout Fehler beim Server: $e');
    }
  }

  static Future<Map<String, String>> getHeaders() async {
    final token = await getToken();
    return {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    };
  }

  static Future<int?> getCurrentUserId() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getInt('user_id');
  }

  static Future<Map<String, dynamic>> register(
    String name,
    String email,
    String password,
  ) async {
    try {
      final response = await http.post(
        Uri.parse('$apiBaseUrl/register'),
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: jsonEncode({
          'name': name,
          'email': email,
          'password': password,
          'password_confirmation':
              password, // <-- Wichtig für Laravel 'confirmed'
        }),
      );

      final data = jsonDecode(response.body);

      if (response.statusCode == 201 || response.statusCode == 200) {
        // Erfolg: Token speichern etc.
        return {'success': true, 'message': 'Registrierung erfolgreich'};
      } else {
        // Fehler: Laravel gibt "errors" zurück
        String errorMessage = 'Ein Fehler ist aufgetreten.';
        if (data['errors'] != null) {
          // Nimm die erste Fehlermeldung aus dem errors-Objekt
          final errors = data['errors'] as Map<String, dynamic>;
          if (errors.isNotEmpty) {
            errorMessage =
                errors.values.first[0]; // z.B. "Das Passwort ist zu kurz."
          }
        } else if (data['message'] != null) {
          errorMessage = data['message'];
        }
        return {'success': false, 'message': errorMessage};
      }
    } catch (e) {
      return {'success': false, 'message': 'Netzwerkfehler: $e'};
    }
  }
}
