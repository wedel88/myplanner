import 'package:material_ui/material_ui.dart';

import '../services/attachment_service.dart';

Future<void> downloadAttachment(
  BuildContext context,
  int attachmentId,
  String fileName,
) async {
  try {
    await AttachmentService.save(attachmentId, fileName);
  } catch (error) {
    if (!context.mounted) return;

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(error.toString().replaceFirst('Exception: ', '')),
        backgroundColor: Colors.red,
      ),
    );
  }
}
