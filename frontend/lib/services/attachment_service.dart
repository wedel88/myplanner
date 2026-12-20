import 'dart:typed_data';

import 'package:http/http.dart' as http;

import '../config/server_config.dart';
import 'auth_service.dart';

import 'package:file_picker/file_picker.dart';

class AttachmentService {
  static Future<Uint8List> download(int attachmentId) async {
    final token = await AuthService.getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Du bist nicht angemeldet.');
    }

    final response = await http
        .get(
          Uri.parse('$serverBaseUrl/api/attachments/$attachmentId/download'),
          headers: {
            'Accept': 'application/octet-stream',
            'Authorization': 'Bearer $token',
          },
        )
        .timeout(const Duration(seconds: 60));

    switch (response.statusCode) {
      case 200:
        return response.bodyBytes;

      case 401:
        throw Exception('Deine Anmeldung ist nicht mehr gültig.');

      case 403:
        throw Exception('Du hast keinen Zugriff auf diese Datei.');

      case 404:
        throw Exception('Die Datei wurde nicht gefunden.');

      default:
        throw Exception(
          'Datei konnte nicht geladen werden (${response.statusCode}).',
        );
    }
  }

  static Future<void> save(int attachmentId, String fileName) async {
    final bytes = await download(attachmentId);

    await FilePicker.saveFile(
      dialogTitle: 'Datei speichern',
      fileName: fileName,
      bytes: bytes,
    );
  }
}
