import 'package:flutter/material.dart';
import '../core/api_config.dart';
import '../core/app_theme.dart';

class ServiceTabModel {
  const ServiceTabModel({
    required this.slug,
    required this.name,
    required this.headerLabel,
    required this.headerColor,
    this.id,
    this.tagline,
    this.iconUrl,
    this.isTemplateOnly = false,
    this.sortOrder = 0,
    this.headerVisible = true,
  });

  final int? id;
  final String slug;
  final String name;
  final String headerLabel;
  final Color headerColor;
  final String? tagline;
  final String? iconUrl;
  final bool isTemplateOnly;

  /// Position set in the admin panel (lower first) and whether the admin shows it in the app header.
  final int sortOrder;
  final bool headerVisible;

  String get displayLabel =>
      headerLabel.trim().isNotEmpty ? headerLabel.trim() : name;

  factory ServiceTabModel.fromJson(Map<String, dynamic> json) {
    final slug = (json['slug'] ?? 'grocery').toString().toLowerCase();
    return ServiceTabModel(
      id: (json['id'] as num?)?.toInt(),
      slug: slug,
      name: (json['name'] ?? slug).toString(),
      headerLabel:
          (json['header_label'] ?? json['label'] ?? json['name'] ?? slug)
              .toString(),
      headerColor: AppTheme.parseColor(
        json['header_color'],
        AppTheme.defaultColorForSlug(slug),
      ),
      tagline: json['tagline']?.toString(),
      iconUrl: ApiConfig.resolveMedia(json['header_icon_url']),
      isTemplateOnly: false,
      sortOrder: (json['sort_order'] as num?)?.toInt() ?? 0,
      headerVisible: json['header_visible'] is bool
          ? json['header_visible'] as bool
          : json['header_visible'] != 0 && json['header_visible'] != '0',
    );
  }
}
