import 'dart:typed_data';

import 'package:material_ui/material_ui.dart';

import '../services/avatar_service.dart';

class AuthenticatedAvatar extends StatefulWidget {
  final String? avatarPath;
  final double radius;
  final Color backgroundColor;
  final Color iconColor;
  final double iconSize;

  const AuthenticatedAvatar({
    super.key,
    required this.avatarPath,
    this.radius = 20,
    this.backgroundColor = Colors.grey,
    this.iconColor = Colors.white,
    this.iconSize = 24,
  });

  @override
  State<AuthenticatedAvatar> createState() => _AuthenticatedAvatarState();
}

class _AuthenticatedAvatarState extends State<AuthenticatedAvatar> {
  late Future<Uint8List?> _avatarFuture;

  @override
  void initState() {
    super.initState();
    _avatarFuture = AvatarService.load(widget.avatarPath);
  }

  @override
  void didUpdateWidget(covariant AuthenticatedAvatar oldWidget) {
    super.didUpdateWidget(oldWidget);

    if (oldWidget.avatarPath != widget.avatarPath) {
      _avatarFuture = AvatarService.load(widget.avatarPath);
    }
  }

  Widget _placeholder() {
    return Center(
      child: Icon(Icons.person, size: widget.iconSize, color: widget.iconColor),
    );
  }

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: widget.radius * 2,
      height: widget.radius * 2,
      child: ClipOval(
        child: ColoredBox(
          color: widget.backgroundColor,
          child: FutureBuilder<Uint8List?>(
            future: _avatarFuture,
            builder: (context, snapshot) {
              final bytes = snapshot.data;

              if (snapshot.connectionState != ConnectionState.done ||
                  snapshot.hasError ||
                  bytes == null ||
                  bytes.isEmpty) {
                return _placeholder();
              }

              return Image.memory(
                bytes,
                fit: BoxFit.cover,
                errorBuilder: (context, error, stackTrace) {
                  return _placeholder();
                },
              );
            },
          ),
        ),
      ),
    );
  }
}
