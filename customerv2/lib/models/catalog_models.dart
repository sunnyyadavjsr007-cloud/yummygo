import '../core/api_config.dart';

class ProductItem {
  const ProductItem({
    required this.id,
    required this.name,
    required this.price,
    required this.mrp,
    this.restaurantId,
    this.restaurantName,
    this.unit,
    this.description,
    this.image,
    this.rating,
    this.isVeg = true,
    this.inStock = true,
    this.isBestseller = false,
    this.isRecommended = false,
    this.eta,
    this.images = const [],
    this.specs = const [],
  });

  /// Every picture of the product, main one first.
  final List<String> images;

  /// Attribute answers the admin filled in (label, value), shown under Product Details.
  final List<(String, String)> specs;

  final int id;
  final int? restaurantId;
  final String? restaurantName;
  final String name;
  final double price;
  final double mrp;
  final String? unit;
  final String? description;
  final String? image;
  final double? rating;
  final bool isVeg;
  final bool inStock;
  final bool isBestseller;
  final bool isRecommended;
  final String? eta;

  int get discountPercent =>
      (mrp > price && mrp > 0) ? (((mrp - price) / mrp) * 100).round() : 0;

  factory ProductItem.fromJson(Map<String, dynamic> json) {
    final rawPrice = _toDouble(
      json['discounted_price'] ??
          json['discount_price'] ??
          json['final_price'] ??
          json['price'],
    );
    final rawMrp = _toDouble(json['mrp'] ?? json['price']);
    final price = rawPrice > 0 ? rawPrice : rawMrp;
    final mrp = rawMrp >= price ? rawMrp : price;
    final foodType = (json['food_type'] ?? '').toString().toLowerCase();
    final rawVeg = json['is_veg'];
    final isVeg = foodType == 'non_veg' || foodType == 'non-veg'
        ? false
        : (rawVeg != false &&
              rawVeg != 0 &&
              rawVeg != '0' &&
              rawVeg != 'false');

    return ProductItem(
      id: (json['id'] as num?)?.toInt() ?? 0,
      restaurantId: (json['restaurant_id'] as num?)?.toInt(),
      restaurantName:
          json['restaurant_name']?.toString() ??
          (json['restaurant'] is Map
              ? (json['restaurant'] as Map)['name']?.toString()
              : null),
      name: (json['name'] ?? '').toString(),
      price: price,
      mrp: mrp,
      unit: (json['unit'] ?? json['weight'] ?? '').toString(),
      description: json['description']?.toString(),
      image: ApiConfig.resolveMedia(json['image'] ?? json['image_url']),
      rating: _toDoubleOrNull(json['rating']),
      isVeg: isVeg,
      inStock: json['is_available'] != false && json['in_stock'] != false,
      isBestseller: json['is_bestseller'] == true || json['is_bestseller'] == 1,
      isRecommended:
          json['is_recommended'] == true || json['is_recommended'] == 1,
      eta: json['eta']?.toString(),
      images: [
        for (final i in (json['images'] is List ? json['images'] as List : const []))
          if (ApiConfig.resolveMedia(i) != null) ApiConfig.resolveMedia(i)!,
      ],
      specs: [
        for (final s in (json['specifications'] is List ? json['specifications'] as List : const []))
          if (s is Map && '${s['label'] ?? ''}'.isNotEmpty && '${s['value'] ?? ''}'.isNotEmpty) ('${s['label']}', '${s['value']}'),
      ],
    );
  }
}

class StoreModel {
  const StoreModel({
    required this.id,
    required this.name,
    this.image,
    this.tagImage,
    this.cuisines,
    this.deliveryTime,
    this.rating = 0,
    this.address,
    this.city,
    this.freeDeliveryThreshold,
    this.isOpen = true,
    this.serviceType = 'food',
  });

  final int id;
  final String name;
  final String? image;
  final String? tagImage;
  final String? cuisines;
  final String? deliveryTime;
  final double rating;
  final String? address;
  final String? city;
  final double? freeDeliveryThreshold;
  final bool isOpen;
  final String serviceType;

  factory StoreModel.fromJson(Map<String, dynamic> json) {
    final rawThreshold = _toDoubleOrNull(
      json['free_delivery_threshold'] ??
          json['free_delivery_above'] ??
          json['free_delivery_min_order'],
    );
    final rawTag = json['tag'];
    final tagImage = ApiConfig.resolveMedia(
      json['tag_image'] ?? (rawTag is Map ? rawTag['image'] : null),
    );
    return StoreModel(
      id: (json['id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '').toString(),
      image: ApiConfig.resolveMedia(
        json['banner_image'] ??
            json['image'] ??
            json['cover_image'] ??
            json['logo_image'] ??
            json['logo'],
      ),
      tagImage: tagImage,
      cuisines:
          (json['cuisine_text'] ??
                  json['cuisines'] ??
                  json['cuisine_type'] ??
                  '')
              .toString(),
      deliveryTime: (json['delivery_time'] ?? json['eta'] ?? '').toString(),
      rating: _toDouble(json['rating']),
      address: json['address']?.toString(),
      city: json['city']?.toString(),
      freeDeliveryThreshold: (rawThreshold != null && rawThreshold > 0)
          ? rawThreshold
          : null,
      isOpen: json['is_open'] != false,
      serviceType: (json['service_type'] ?? 'food').toString(),
    );
  }
}

class CategoryItem {
  const CategoryItem({
    required this.id,
    required this.name,
    this.image,
    this.banner,
    this.isFeatured = false,
    this.headerBg,
    this.headerFont,
    this.searchHints = const [],
  });

  final int? id;
  final String name;
  final String? image;

  /// Wide picture for the top of the category page.
  final String? banner;
  final bool isFeatured;

  /// Header colours and rotating search phrases the admin set for this category (hex such as #FFB616).
  final String? headerBg;
  final String? headerFont;
  final List<String> searchHints;

  factory CategoryItem.fromJson(Map<String, dynamic> json) {
    return CategoryItem(
      id: (json['id'] as num?)?.toInt(),
      name: (json['name'] ?? '').toString(),
      image: ApiConfig.resolveMedia(
        json['image'] ?? json['image_url'] ?? json['icon'] ?? json['logo'],
      ),
      banner: ApiConfig.resolveMedia(json['banner']),
      isFeatured: json['is_featured'] == true || json['is_featured'] == 1,
      headerBg: (json['header_bg_color'] ?? '').toString().isEmpty ? null : json['header_bg_color'].toString(),
      headerFont: (json['header_font_color'] ?? '').toString().isEmpty ? null : json['header_font_color'].toString(),
      searchHints: [
        for (final h in (json['search_hints'] is List ? json['search_hints'] as List : const []))
          if ('$h'.trim().isNotEmpty) '$h',
      ],
    );
  }
}

double _toDouble(dynamic value) {
  if (value is num) return value.toDouble();
  return double.tryParse(value?.toString() ?? '') ?? 0;
}

double? _toDoubleOrNull(dynamic value) {
  if (value == null) return null;
  if (value is num) return value.toDouble();
  return double.tryParse(value.toString());
}
