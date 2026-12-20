part of '../mobility_screens.dart';

class ParcelVehicleType {
  const ParcelVehicleType({
    required this.id,
    required this.name,
    required this.maxWeightKg,
    required this.baseFare,
    required this.perKmFare,
    this.description = '',
    this.image,
  });

  final int id;
  final String name;
  final double maxWeightKg;
  final double baseFare;
  final double perKmFare;
  final String description;
  final String? image;

  factory ParcelVehicleType.fromJson(Map<String, dynamic> j) {
    double numD(dynamic v, [double fb = 0]) => double.tryParse('${v ?? ''}') ?? fb;
    return ParcelVehicleType(
      id: int.tryParse('${j['id'] ?? 0}') ?? 0,
      name: '${j['name'] ?? 'Vehicle'}'.trim(),
      maxWeightKg: numD(j['max_weight_kg'] ?? j['capacity_kg'], 15),
      baseFare: numD(j['base_fare'], 39),
      perKmFare: numD(j['per_km_fare'], 8),
      description: '${j['description'] ?? ''}'.trim(),
      image: j['image']?.toString() ?? j['icon']?.toString(),
    );
  }

  IconData get iconData {
    final n = name.toLowerCase();
    if (n.contains('truck') || n.contains('ace') || n.contains('mini')) {
      return Icons.local_shipping_rounded;
    }
    if (n.contains('auto') || n.contains('3') || n.contains('wheeler')) {
      return Icons.electric_rickshaw_rounded;
    }
    if (n.contains('scooter') || n.contains('box')) {
      return Icons.electric_scooter_rounded;
    }
    return Icons.two_wheeler_rounded;
  }
}

class ParcelEstimate {
  const ParcelEstimate({
    required this.baseFare,
    required this.distanceCharge,
    required this.weightCharge,
    required this.optionCharge,
    required this.fragileCharge,
    required this.insuranceCharge,
    required this.platformFee,
    required this.tax,
    required this.discount,
    required this.subtotal,
    required this.total,
    this.distanceKm,
    this.couponCode,
  });

  final double baseFare;
  final double distanceCharge;
  final double weightCharge;
  final double optionCharge;
  final double fragileCharge;
  final double insuranceCharge;
  final double platformFee;
  final double tax;
  final double discount;
  final double subtotal;
  final double total;
  final double? distanceKm;
  final String? couponCode;

  factory ParcelEstimate.fromJson(Map<String, dynamic> j) {
    double d(dynamic v) => double.tryParse('${v ?? ''}') ?? 0;
    return ParcelEstimate(
      baseFare: d(j['base_fare']),
      distanceCharge: d(j['distance_charge'] ?? j['delivery_fee']),
      weightCharge: d(j['weight_charge']),
      optionCharge: d(j['option_charge']),
      fragileCharge: d(j['fragile_charge']),
      insuranceCharge: d(j['insurance_charge']),
      platformFee: d(j['platform_fee']),
      tax: d(j['tax']),
      discount: d(j['discount']),
      subtotal: d(j['subtotal']),
      total: d(j['total'] ?? j['total_fare'] ?? j['estimated_fare']),
      distanceKm: double.tryParse('${j['distance_km'] ?? ''}'),
      couponCode: j['coupon_code']?.toString(),
    );
  }
}

class ParcelOrderModel {
  const ParcelOrderModel({
    required this.id,
    required this.orderNumber,
    required this.status,
    required this.paymentMethod,
    required this.paymentStatus,
    required this.total,
    required this.pickupAddress,
    required this.dropAddress,
    this.pickupLat,
    this.pickupLng,
    this.dropLat,
    this.dropLng,
    this.senderName = '',
    this.senderPhone = '',
    this.receiverName = '',
    this.receiverPhone = '',
    this.packageType = 'Parcel',
    this.content = '',
    this.declaredWeightKg = 0,
    this.actualWeightKg,
    this.weightVerificationStatus = 'pending',
    this.weightAdjustmentAmount = 0,
    this.weightProofImage,
    this.pickupOtp,
    this.deliveryOtp,
    this.isFragile = false,
    this.vehicleName,
    this.driverName,
    this.driverPhone,
    this.createdAt,
  });

  final int id;
  final String orderNumber;
  final String status;
  final String paymentMethod;
  final String paymentStatus;
  final double total;
  final String pickupAddress;
  final String dropAddress;
  final double? pickupLat;
  final double? pickupLng;
  final double? dropLat;
  final double? dropLng;
  final String senderName;
  final String senderPhone;
  final String receiverName;
  final String receiverPhone;
  final String packageType;
  final String content;
  final double declaredWeightKg;
  final double? actualWeightKg;
  final String weightVerificationStatus;
  final double weightAdjustmentAmount;
  final String? weightProofImage;
  final String? pickupOtp;
  final String? deliveryOtp;
  final bool isFragile;
  final String? vehicleName;
  final String? driverName;
  final String? driverPhone;
  final DateTime? createdAt;

  bool get isDelivered => status == 'delivered' || status == 'completed';
  bool get isCancelled => status == 'cancelled' || status == 'delivery_failed';
  bool get isWeightVerified =>
      weightVerificationStatus == 'matched' ||
      weightVerificationStatus == 'adjusted';
  bool get needsAdjustmentPayment => paymentStatus == 'pending_adjustment';

  factory ParcelOrderModel.fromJson(Map<String, dynamic> j) {
    final parcel = j['parcel_order'] is Map
        ? Map<String, dynamic>.from(j['parcel_order'] as Map)
        : (j['parcel'] is Map
            ? Map<String, dynamic>.from(j['parcel'] as Map)
            : const <String, dynamic>{});
    final pickup = parcel['pickup_address'] is Map
        ? Map<String, dynamic>.from(parcel['pickup_address'] as Map)
        : (j['customer_address'] is Map
            ? Map<String, dynamic>.from(j['customer_address'] as Map)
            : const <String, dynamic>{});
    final drop = parcel['drop_address'] is Map
        ? Map<String, dynamic>.from(parcel['drop_address'] as Map)
        : const <String, dynamic>{};
    final driver = j['driver'] is Map
        ? Map<String, dynamic>.from(j['driver'] as Map)
        : const <String, dynamic>{};
    final vehicle = parcel['vehicle_type'] is Map
        ? Map<String, dynamic>.from(parcel['vehicle_type'] as Map)
        : const <String, dynamic>{};

    double? optD(dynamic v) => double.tryParse('${v ?? ''}');
    double d(dynamic v) => optD(v) ?? 0;

    return ParcelOrderModel(
      id: int.tryParse('${j['id'] ?? 0}') ?? 0,
      orderNumber: '${j['order_number'] ?? 'PRC-${j['id'] ?? ''}'}',
      status: '${j['status'] ?? 'pending'}'.toLowerCase(),
      paymentMethod: '${j['payment_method'] ?? 'cod'}'.toLowerCase(),
      paymentStatus: '${j['payment_status'] ?? 'pending'}'.toLowerCase(),
      total: d(j['total']),
      pickupAddress:
          '${pickup['address'] ?? j['pickup_address'] ?? ''}'.trim(),
      dropAddress:
          '${drop['address'] ?? j['delivery_address'] ?? j['drop_address'] ?? ''}'
              .trim(),
      pickupLat: optD(pickup['latitude'] ?? pickup['lat']),
      pickupLng: optD(pickup['longitude'] ?? pickup['lng']),
      dropLat: optD(drop['latitude'] ?? drop['lat'] ?? j['delivery_lat']),
      dropLng: optD(drop['longitude'] ?? drop['lng'] ?? j['delivery_lng']),
      senderName: '${parcel['sender_name'] ?? j['customer_name'] ?? ''}'.trim(),
      senderPhone:
          '${parcel['sender_phone'] ?? j['customer_phone'] ?? ''}'.trim(),
      receiverName: '${parcel['receiver_name'] ?? ''}'.trim(),
      receiverPhone: '${parcel['receiver_phone'] ?? ''}'.trim(),
      packageType: '${parcel['package_type'] ?? 'Parcel'}'.trim(),
      content: '${parcel['content'] ?? ''}'.trim(),
      declaredWeightKg: d(parcel['declared_weight_kg'] ?? parcel['weight_kg']),
      actualWeightKg: optD(parcel['actual_weight_kg']),
      weightVerificationStatus:
          '${parcel['weight_verification_status'] ?? 'pending'}'.toLowerCase(),
      weightAdjustmentAmount: d(parcel['weight_adjustment_amount']),
      weightProofImage: parcel['weight_proof_image']?.toString(),
      pickupOtp: parcel['pickup_otp']?.toString(),
      deliveryOtp:
          parcel['delivery_otp']?.toString() ?? j['delivery_otp']?.toString(),
      isFragile: parcel['is_fragile'] == true || parcel['is_fragile'] == 1,
      vehicleName: vehicle['name']?.toString(),
      driverName: driver['name']?.toString(),
      driverPhone: driver['phone']?.toString(),
      createdAt: DateTime.tryParse('${j['created_at'] ?? ''}')?.toLocal(),
    );
  }
}
