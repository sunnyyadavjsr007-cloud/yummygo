import 'package:flutter/material.dart';
import '../core/app_theme.dart';
import '../core/api_config.dart';
import 'catalog_models.dart';

class HomeLayoutResponse {
  const HomeLayoutResponse({
    required this.service,
    required this.headerBg,
    required this.headerTextColor,
    required this.etaLabel,
    required this.defaultCardDesign,
    required this.sections,
    this.serviceable = true,
    this.nearbyStoresCount,
    this.areaCount = 0,
    this.headerImage,
    this.tabTextColor,
    this.tabActiveTextColor,
    this.tabs = const [],
    this.activeTab,
  });

  final String service;
  final Color headerBg;
  final Color headerTextColor;
  final String etaLabel;
  final Map<String, dynamic> defaultCardDesign;
  final List<HomeLayoutSection> sections;

  /// Picture behind the header (per tab) and the category tabs of a category-wise home (empty for a single home).
  final String? headerImage;

  /// Colours of the service tab labels (Quick / Food / …) set in the builder's header form; null = app default.
  final Color? tabTextColor;
  final Color? tabActiveTextColor;
  final List<HomeTab> tabs;
  final String? activeTab;

  /// False when the backend found no store/area serving the supplied lat/lng.
  final bool serviceable;

  /// Stores found for the location (null when no location was sent).
  final int? nearbyStoresCount;

  /// Delivery areas covering the location. >0 with no stores means "area covered, no store yet".
  final int areaCount;

  bool get noStoreInArea =>
      areaCount > 0 && (service == 'food' || service == 'grocery') && nearbyStoresCount == 0;

  /// True when a location was sent and nothing serves it (no area, or no store for food / quick).
  bool get notServed =>
      !serviceable ||
      ((service == 'food' || service == 'grocery') && nearbyStoresCount == 0);

  factory HomeLayoutResponse.fromJson(
    Map<String, dynamic> json,
    String fallbackService,
  ) {
    final service = (json['service'] ?? fallbackService).toString();
    final header = json['header'] is Map
        ? Map<String, dynamic>.from(json['header'] as Map)
        : const <String, dynamic>{};
    final defaultCard = json['default_product_card'] is Map
        ? Map<String, dynamic>.from(json['default_product_card'] as Map)
        : const <String, dynamic>{};
    final rawSections = json['sections'] as List? ?? const [];

    final loc = json['location'] is Map ? json['location'] as Map : const {};

    return HomeLayoutResponse(
      service: service,
      serviceable: loc['serviceable'] != false,
      nearbyStoresCount: int.tryParse('${loc['nearby_stores_count'] ?? ''}'),
      areaCount: loc['delivery_area_ids'] is List ? (loc['delivery_area_ids'] as List).length : 0,
      headerBg: AppTheme.parseColor(
        header['bg'],
        AppTheme.defaultColorForSlug(service),
      ),
      headerTextColor: AppTheme.parseColor(header['text_color'], Colors.white),
      headerImage: ApiConfig.resolveMedia(header['image']),
      tabTextColor: (header['tab_text_color'] ?? '').toString().isEmpty
          ? null
          : AppTheme.parseColor(
              header['tab_text_color'],
              const Color(0xFF0F172A),
            ),
      tabActiveTextColor:
          (header['tab_active_text_color'] ?? '').toString().isEmpty
          ? null
          : AppTheme.parseColor(header['tab_active_text_color'], Colors.white),
      activeTab: json['active_tab']?.toString(),
      tabs: (json['category_tabs'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => HomeTab.fromJson(Map<String, dynamic>.from(e)))
          .toList(),
      etaLabel: (header['eta_label'] ?? '').toString(),
      defaultCardDesign: defaultCard,
      sections: rawSections
          .whereType<Map>()
          .map(
            (s) => HomeLayoutSection.fromJson(
              Map<String, dynamic>.from(s),
              defaultCard,
            ),
          )
          .toList(),
    );
  }
}

class HomeLayoutSection {
  const HomeLayoutSection({
    required this.id,
    required this.type,
    required this.title,
    this.subtitle,
    required this.config,
    required this.productCardDesign,
    required this.items,
    this.style = const {},
  });

  final String id;
  final String type;
  final String title;
  final String? subtitle;
  final Map<String, dynamic> config;
  final Map<String, dynamic> productCardDesign;
  final List<Map<String, dynamic>> items;

  /// Look set in the builder form: background (colour / gradient / picture), spacing, radius, text colour.
  final Map<String, dynamic> style;

  factory HomeLayoutSection.fromJson(
    Map<String, dynamic> json,
    Map<String, dynamic> fallbackCardDesign,
  ) {
    final rawItems = json['items'] as List? ?? const [];
    return HomeLayoutSection(
      id: (json['id'] ?? '').toString(),
      type: (json['type'] ?? 'product_rail').toString(),
      title: (json['title'] ?? '').toString(),
      subtitle: json['subtitle']?.toString(),
      config: json['config'] is Map
          ? Map<String, dynamic>.from(json['config'] as Map)
          : const {},
      productCardDesign: json['product_card_design'] is Map
          ? Map<String, dynamic>.from(json['product_card_design'] as Map)
          : fallbackCardDesign,
      items: rawItems
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList(),
      style: {
        for (final k in const [
          'bg_type',
          'bg_color',
          'bg_color2',
          'bg_gradient',
          'bg_image',
          'bg_fit',
          'bg_overlay',
          'bg_overlay_opacity',
          'padding_v',
          'padding_h',
          'margin_top',
          'margin_bottom',
          'margin_h',
          'radius',
          'text_color',
        ])
          if (json[k] != null && '${json[k]}'.isNotEmpty) k: json[k],
      },
    );
  }
}

/// One tab of a category-wise home (All, a category, or a custom tab).
class HomeTab {
  const HomeTab({
    required this.id,
    required this.kind,
    required this.name,
    this.image,
    this.children = const [],
  });

  final String id;
  final String kind;
  final String name;
  final String? image;
  final List<CategoryItem> children;

  factory HomeTab.fromJson(Map<String, dynamic> json) => HomeTab(
    id: (json['id'] ?? '').toString(),
    kind: (json['kind'] ?? 'custom').toString(),
    name: (json['name'] ?? '').toString(),
    image: ApiConfig.resolveMedia(json['image'] ?? json['icon']),
    children: (json['children'] as List? ?? const [])
        .whereType<Map>()
        .map((e) => CategoryItem.fromJson(Map<String, dynamic>.from(e)))
        .toList(),
  );
}
