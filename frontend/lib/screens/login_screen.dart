import 'package:material_ui/material_ui.dart';

import '../services/auth_service.dart';
import 'project_grid_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();
  final _nameController = TextEditingController();
  bool _isRegisterMode = false;
  bool _isLoading = false;

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    _nameController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_isLoading) return;

    final email = _emailController.text.trim();
    final password = _passwordController.text;
    final name = _nameController.text.trim();

    if (email.isEmpty || password.isEmpty) return;
    if (_isRegisterMode && name.isEmpty) return;

    setState(() => _isLoading = true);

    Map<String, dynamic> result;
    if (_isRegisterMode) {
      result = await AuthService.register(name, email, password);
    } else {
      result = await AuthService.login(email, password);
    }

    if (!mounted) return;
    setState(() => _isLoading = false);

    if (result['success'] == true) {
      if (_isRegisterMode) {
        // NEU: Nach der Registrierung NICHT zum Home-Screen, sondern zurück zum Login
        setState(() {
          _isRegisterMode = false;
          _passwordController.clear(); // Passwortfeld leeren
          // _emailController behalten wir, damit der Nutzer es nicht neu tippen muss
        });
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'Registrierung erfolgreich! Bitte logge dich jetzt ein.',
            ),
            backgroundColor: Colors.green,
          ),
        );
      } else {
        // Nach dem Login geht es direkt zum Home-Screen
        Navigator.pushReplacement(
          context,
          MaterialPageRoute(builder: (_) => const ProjectGridScreen()),
        );
      }
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(result['message']), backgroundColor: Colors.red),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.grey.shade100, // Etwas hellerer Hintergrund
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24.0),
          child: Container(
            width: 400, // Perfekt zentriert für Web, passt sich auf Mobile an
            padding: const EdgeInsets.all(24.0),
            decoration: BoxDecoration(
              color: const Color(0xFFF7F4EF), // Cremiger, warmer Ton
              borderRadius: BorderRadius.circular(16.0), // Abgerundete Ecken
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.08),
                  blurRadius: 12,
                  offset: const Offset(0, 4), // Dezenter Schatten für Tiefe
                ),
              ],
            ),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Center(
                  child: Icon(Icons.task_alt, size: 80, color: Colors.blue),
                ),
                const SizedBox(height: 16),
                Text(
                  _isRegisterMode ? 'Registrieren' : 'Willkommen zurück',
                  style: const TextStyle(
                    fontSize: 24,
                    fontWeight: FontWeight.bold,
                  ),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 32),
                if (_isRegisterMode) ...[
                  TextField(
                    controller: _nameController,
                    decoration: const InputDecoration(
                      labelText: 'Name',
                      border: OutlineInputBorder(),
                      filled: true,
                      fillColor: Colors.white,
                    ),
                    textInputAction: TextInputAction.next,
                  ),
                  const SizedBox(height: 16),
                ],
                TextField(
                  controller: _emailController,
                  decoration: const InputDecoration(
                    labelText: 'E-Mail',
                    border: OutlineInputBorder(),
                    filled: true,
                    fillColor: Colors.white,
                  ),
                  keyboardType: TextInputType.emailAddress,
                  textInputAction: TextInputAction.next,
                ),
                const SizedBox(height: 16),
                TextField(
                  controller: _passwordController,
                  decoration: InputDecoration(
                    labelText: 'Passwort',
                    border: const OutlineInputBorder(),
                    filled: true,
                    fillColor: Colors.white,
                    // NEU: Das Info-Icon mit Tooltip
                    suffixIcon: Tooltip(
                      message: 'Mindestens 6 Zeichen. Für mehr Sicherheit werden längere, individuelle Passwörter empfohlen.',
                      triggerMode: TooltipTriggerMode.tap, // Für Handy (Finger)
                      child: const Icon(
                        Icons.info_outline,
                        color: Colors.grey,
                        size: 20,
                      ),
                    ),
                  ),
                  obscureText: true,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (value) => _submit(),
                ),
                const SizedBox(height: 24),
                SizedBox(
                  height: 50,
                  child: ElevatedButton(
                    onPressed: _isLoading ? null : _submit,
                    child: _isLoading
                        ? const SizedBox(
                            width: 24,
                            height: 24,
                            child: CircularProgressIndicator(
                              color: Colors.white,
                              strokeWidth: 2.5,
                            ),
                          )
                        : Text(
                            _isRegisterMode ? 'Konto erstellen' : 'Einloggen',
                          ),
                  ),
                ),
                const SizedBox(height: 16),
                TextButton(
                  onPressed: _isLoading
                      ? null
                      : () =>
                            setState(() => _isRegisterMode = !_isRegisterMode),
                  child: Text(
                    _isRegisterMode
                        ? 'Schon ein Konto? Hier einloggen.'
                        : 'Noch kein Konto? Hier registrieren.',
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
