import '../core/api_config.dart';
import 'catalog_models.dart';

class UserModel {
  const UserModel({
    required this.id,
    required this.name,
    this.email,
    this.phone,
  });

  final int id;
  final String name;
  final String? email;
  final String? phone;

  factory UserModel.fromJson(Map<String, dynamic> json) => UserModel(
    id: (json['id'] as num?)?.toInt() ?? 0,
    name: (json['name'] ?? 'Guest').toString(),
    email: json['email']?.toString(),
    phone: json['phone']?.toString(),
  );
}

class AddressModel {
  const AddressModel({
    required this.id,
    required this.label,
    required this.addressLine,
    this.city,
    this.latitude,
    this.longitude,
    this.isDefault = false,
  });

  final int id;
  final String label;
  final String addressLine;
  final String? city;
  final double? latitude;
  final double? longitude;
  final bool isDefault;

  factory AddressModel.fromJson(Map<String, dynamic> json) => AddressModel(
    id: (json['id'] as num?)?.toInt() ?? 0,
    label: (json['label'] ?? json['type'] ?? 'Address').toString(),
    addressLine: (json['address'] ?? json['address_line_1'] ?? '').toString(),
    city: json['city']?.toString(),
    latitude: double.tryParse(json['latitude']?.toString() ?? ''),
    longitude: double.tryParse(json['longitude']?.toString() ?? ''),
    isDefault: json['is_default'] == true || json['is_default'] == 1,
  );
}

class CartLine {
  CartLine({required this.product, required this.quantity});

  final ProductItem product;
  int quantity;

  double get lineTotal => product.price * quantity;
}

class OrderModel {
  const OrderModel({
    required this.id,
    required this.orderNumber,
    required this.serviceType,
    required this.status,
    required this.total,
    this.storeName,
    this.createdAt,
    this.pickupOtp,
    this.deliveryOtp,
    this.isParcel = false,
    this.raw = const {},
  });

  final Map<String, dynamic> raw;
  final int id;
  final String orderNumber;
  final String serviceType;
  final String status;
  final double total;
  final String? storeName;
  final String? createdAt;
  final String? pickupOtp;
  final String? deliveryOtp;
  final bool isParcel;

  factory OrderModel.fromJson(
    Map<String, dynamic> json, {
    bool parcel = false,
  }) {
    final rest = json['restaurant'];
    return OrderModel(
      id: (json['id'] as num?)?.toInt() ?? 0,
      orderNumber: (json['order_number'] ?? '#${json['id'] ?? ''}').toString(),
      serviceType: (json['service_type'] ?? (parcel ? 'parcel' : 'order'))
          .toString(),
      status: (json['status'] ?? 'pending').toString(),
      total:
          double.tryParse(
            (json['total'] ?? json['total_amount'] ?? 0).toString(),
          ) ??
          0,
      storeName: rest is Map ? rest['name']?.toString() : null,
      createdAt: json['created_at']?.toString(),
      pickupOtp: json['pickup_otp']?.toString(),
      deliveryOtp: json['delivery_otp']?.toString(),
      isParcel: parcel || json['service_type'] == 'parcel',
      raw: json,
    );
  }
}

class ParcelVehicleTypeModel {
  const ParcelVehicleTypeModel({
    required this.id,
    required this.name,
    required this.baseFare,
    required this.perKmRate,
    required this.maxWeightKg,
    this.iconUrl,
  });

  final int id;
  final String name;
  final double baseFare;
  final double perKmRate;
  final double maxWeightKg;
  final String? iconUrl;

  factory ParcelVehicleTypeModel.fromJson(Map<String, dynamic> json) =>
      ParcelVehicleTypeModel(
        id: (json['id'] as num?)?.toInt() ?? 0,
        name: (json['name'] ?? '').toString(),
        baseFare: double.tryParse('${json['base_fare'] ?? 0}') ?? 0,
        perKmRate: double.tryParse('${json['per_km_rate'] ?? 0}') ?? 0,
        maxWeightKg: double.tryParse('${json['max_weight_kg'] ?? 0}') ?? 0,
        iconUrl: ApiConfig.resolveMedia(json['icon'] ?? json['image']),
      );
}
