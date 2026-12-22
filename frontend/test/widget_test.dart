import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:task_frontend/main.dart';
import 'package:task_frontend/screens/login_screen.dart';
import 'package:task_frontend/services/auth_service.dart';

void main() {
  // Jeder Test beginnt mit einem leeren lokalen Anmeldespeicher.
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  group('MyPlanner Authentifizierung', () {
    // Ohne gespeichertes Token muss die Anmeldung erforderlich sein.
    test('Benutzer ohne Token ist nicht angemeldet', () async {
      final status = await AuthService.checkAuthentication();

      expect(status, AuthStatus.unauthenticated);
    });

    // Prüft das lokale Speichern und Auslesen eines Zugangstokens.
    test('Zugangstoken kann gespeichert werden', () async {
      await AuthService.saveToken('test-token');

      expect(await AuthService.getToken(), 'test-token');
    });

    // Beim Entfernen der Anmeldung dürfen keine Benutzerdaten verbleiben.
    test('Lokale Anmeldedaten werden vollständig entfernt', () async {
      SharedPreferences.setMockInitialValues({
        'auth_token': 'test-token',
        'user_id': 42,
      });

      await AuthService.deleteToken();

      expect(await AuthService.getToken(), isNull);
      expect(await AuthService.getCurrentUserId(), isNull);
    });

    // Geschützte API-Anfragen müssen das gespeicherte Token enthalten.
    test('API-Header enthalten das Zugangstoken', () async {
      await AuthService.saveToken('test-token');

      final headers = await AuthService.getHeaders();

      expect(headers['Authorization'], 'Bearer test-token');
      expect(headers['Accept'], 'application/json');
    });

    // Ohne Anmeldung darf kein Authorization-Header gesendet werden.
    test('API-Header ohne Anmeldung enthalten kein Token', () async {
      final headers = await AuthService.getHeaders();

      expect(headers.containsKey('Authorization'), isFalse);
    });

    // Die Anwendung muss ohne gespeicherte Anmeldung den Login anzeigen.
    testWidgets('App startet ohne Token im LoginScreen', (tester) async {
      await tester.pumpWidget(const MyPlannerApp());
      await tester.pumpAndSettle();

      expect(find.byType(LoginScreen), findsOneWidget);
    });
  });
}
