import 'package:material_ui/material_ui.dart';

import 'screens/login_screen.dart';
import 'screens/project_grid_screen.dart';
import 'services/auth_service.dart';
import '/screens/profile_screen.dart';
import '/screens/user_dashboard_screen.dart';

void main() {
  runApp(const MyPlannerApp());
}

class MyPlannerApp extends StatelessWidget {
  const MyPlannerApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'MyPlanner',
      debugShowCheckedModeBanner: false,
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      supportedLocales: const [Locale('de'), Locale('en')],
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: Colors.blue),
        useMaterial3: true,
      ),
      home: const AuthCheckScreen(),
      // 👇 HIER MÜSSEN DIE ROUTEN REGISTRIERT WERDEN
      routes: {
        '/login': (context) => const LoginScreen(), // Ersetze 'LoginScreen' mit dem tatsächlichen Namen deiner Login-Klasse
        '/home': (context) => const ProjectGridScreen(),
        '/dashboard': (context) => const UserDashboardScreen(),
        '/profile': (context) => const ProfileScreen(),
      },
    );
  }
}

class AuthCheckScreen extends StatefulWidget {
  const AuthCheckScreen({super.key});

  @override
  State<AuthCheckScreen> createState() => _AuthCheckScreenState();
}

class _AuthCheckScreenState extends State<AuthCheckScreen> {
  bool _isChecking = true;

  @override
  void initState() {
    super.initState();
    _checkAuth();
  }

  Future<void> _checkAuth() async {
    setState(() => _isChecking = true);

    final status = await AuthService.checkAuthentication();

    if (!mounted) return;

    switch (status) {
      case AuthStatus.authenticated:
        Navigator.pushReplacement(
          context,
          MaterialPageRoute(builder: (_) => const ProjectGridScreen()),
        );
        break;

      case AuthStatus.unauthenticated:
        Navigator.pushReplacement(
          context,
          MaterialPageRoute(builder: (_) => const LoginScreen()),
        );
        break;

      case AuthStatus.unavailable:
        setState(() => _isChecking = false);
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: _isChecking
            ? const CircularProgressIndicator()
            : Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.cloud_off, size: 64, color: Colors.grey),
                    const SizedBox(height: 16),
                    const Text(
                      'Der Server ist momentan nicht erreichbar.',
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 24),
                    ElevatedButton(
                      onPressed: _checkAuth,
                      child: const Text('Erneut versuchen'),
                    ),
                    TextButton(
                      onPressed: () async {
                        // Lokale Anmeldung entfernen und Token-Widerruf versuchen.
                        final revoked = await AuthService.logout();

                        // Prüfen, ob der verwendete BuildContext noch gültig ist.
                        if (!context.mounted) return;

                        // Informieren, falls der Server den Widerruf nicht bestätigt hat.
                        if (!revoked) {
                          ScaffoldMessenger.of(context).showSnackBar(
                            const SnackBar(
                              content: Text(
                                'Lokal abgemeldet. Die serverseitige Abmeldung '
                                'konnte nicht bestätigt werden.',
                              ),
                            ),
                          );
                        }

                        // Zum Login wechseln und bisherige Navigationshistorie entfernen.
                        Navigator.of(
                          context,
                        ).pushNamedAndRemoveUntil('/login', (route) => false);
                      },
                      child: const Text('Abmelden'),
                    ),
                  ],
                ),
              ),
      ),
    );
  }
}
