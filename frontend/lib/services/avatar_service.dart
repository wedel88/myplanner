import 'dart:typed_data';

import 'package:http/http.dart' as http;

import '../config/server_config.dart';
import 'auth_service.dart';

class AvatarService {
  static Future<Uint8List?> load(String? avatarPath) async {
    if (avatarPath == null || avatarPath.isEmpty) {
      return null;
    }

    final validPath = RegExp(r'^avatars/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$');

    if (!validPath.hasMatch(avatarPath)) {
      return null;
    }

    final token = await AuthService.getToken();

    if (token == null || token.isEmpty) {
      return null;
    }

    final response = await http
        .get(
          Uri.parse('$serverBaseUrl/api/$avatarPath'),
          headers: {'Authorization': 'Bearer $token', 'Accept': 'image/*'},
        )
        .timeout(const Duration(seconds: 15));

    if (response.statusCode != 200) {
      return null;
    }

    return response.bodyBytes;
  }
}
