part of '../home_layout_renderer.dart';

class _ShelfTabData {
  const _ShelfTabData({
    required this.label,
    required this.products,
    this.categoryId,
    this.icon,
    this.tag,
  });

  final String label;
  final List<ProductItem> products;
  final int? categoryId;
  final String? icon;
  final String? tag;
}
