part of '../auth_screens.dart';

class _ErrorText extends StatelessWidget {
  const _ErrorText(this.text);
  final String? text;

  @override
  Widget build(BuildContext context) {
    if (text == null || text!.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            Icons.error_outline_rounded,
            color: Color(0xFFE5484D),
            size: 18,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              text!,
              style: const TextStyle(color: Color(0xFFE5484D), fontSize: 13.5),
            ),
          ),
        ],
      ),
    );
  }
}
