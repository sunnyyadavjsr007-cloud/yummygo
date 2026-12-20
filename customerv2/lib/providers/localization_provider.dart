import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../core/api_client.dart';

class SupportedLanguage {
  const SupportedLanguage({
    required this.code,
    required this.name,
    required this.nativeName,
    required this.rtl,
    this.flag,
  });

  final String code;
  final String name;
  final String nativeName;
  final bool rtl;
  final String? flag;

  factory SupportedLanguage.fromJson(Map<dynamic, dynamic> json) {
    final code = (json['code'] ?? json['locale'] ?? 'en')
        .toString()
        .trim()
        .toLowerCase();
    final fallback = _defaultLanguageMap[code];
    final rawNative = (json['native'] ?? json['native_name'] ?? '')
        .toString()
        .trim();
    final name = (json['name'] ?? fallback?.name ?? code.toUpperCase())
        .toString()
        .trim();
    // Prefer rich native script (e.g. हिन्दी, اردو, العربية) if API sent plain English name
    final nativeName =
        (rawNative.isNotEmpty && rawNative.toLowerCase() != name.toLowerCase())
        ? rawNative
        : (fallback?.nativeName ?? (rawNative.isNotEmpty ? rawNative : name));
    return SupportedLanguage(
      code: code,
      name: name,
      nativeName: nativeName,
      rtl:
          json['rtl'] == true ||
          json['rtl']?.toString() == '1' ||
          (fallback?.rtl ?? false),
      flag: json['flag']?.toString() ?? fallback?.flag,
    );
  }
}

const List<SupportedLanguage> _bundledLanguages = [
  SupportedLanguage(
    code: 'en',
    name: 'English',
    nativeName: 'English',
    flag: '🇬🇧',
    rtl: false,
  ),
  SupportedLanguage(
    code: 'hi',
    name: 'Hindi',
    nativeName: 'हिन्दी',
    flag: '🇮🇳',
    rtl: false,
  ),
  SupportedLanguage(
    code: 'es',
    name: 'Spanish',
    nativeName: 'Español',
    flag: '🇪🇸',
    rtl: false,
  ),
  SupportedLanguage(
    code: 'ur',
    name: 'Urdu',
    nativeName: 'اردو',
    flag: '🇵🇰',
    rtl: true,
  ),
  SupportedLanguage(
    code: 'ar',
    name: 'Arabic',
    nativeName: 'العربية',
    flag: '🇸🇦',
    rtl: true,
  ),
];

final Map<String, SupportedLanguage> _defaultLanguageMap = {
  for (final l in _bundledLanguages) l.code: l,
};

/// Built-in v2 UI strings for instant, 100% reliable translation across all 5 languages
/// layered cleanly alongside the JSON files copied from assets/i18n/.
const Map<String, Map<String, String>> _v2CoreStrings = {
  'en': {
    'lang.title': 'Choose your language',
    'lang.subtitle': 'Select your preferred language for the app. You can change it anytime from Account.',
    'lang.continue': 'Continue',
    'lang.save': 'Save language',
    'lang.account_title': 'App language',
    'lang.account_sub': 'Change display language',
    'nav.home': 'Home',
    'nav.categories': 'Categories',
    'nav.brands': 'Brands',
    'nav.account': 'Account',
    'nav.food': 'Food',
    'nav.deals': 'Deals',
    'nav.orders': 'Orders',
    'nav.ride': 'Ride & Parcel',
    'nav.send': 'Send',
    'nav.rentals': 'Rentals',
    'nav.trips': 'Trips',
    'nav.services': 'Services',
    'nav.book': 'Book',
    'nav.bookings': 'Bookings',
    'account.title': 'Your account',
    'account.hi': 'Hi, {name}',
    'account.guest_sub': 'Sign in to sync addresses, orders, wallet & bookings.',
    'account.user_sub': 'Profile, wallet & settings',
    'account.signin_cta': 'Sign in / Create account',
    'account.wallet': 'Wallet balance',
    'account.addresses': 'Saved addresses',
    'account.addresses_sub': 'Manage delivery & pickup pins',
    'account.orders': 'Orders & shipments',
    'account.orders_sub': 'Track live orders & parcel trips',
    'account.signout': 'Sign out',
    'account.signout_sub': 'Log out from this device',
    'account.signout_title': 'Sign out?',
    'account.signout_msg': 'You will be signed out of this device and your active cart will be cleared.',
    'account.stay_signed_in': 'Stay signed in',
    'auth.welcome': 'Welcome back',
    'auth.welcome_sub': 'Sign in to manage your orders, addresses and wallet.',
    'auth.email_tab': 'Email & password',
    'auth.otp_tab': 'Phone OTP',
    'auth.email_hint': 'Email or phone',
    'auth.password_hint': 'Password',
    'auth.phone_hint': 'Mobile number',
    'auth.signin': 'Sign in',
    'auth.send_code': 'Send code',
    'auth.new_here': 'New here?',
    'auth.create_account': 'Create an account',
    'auth.otp_title': '6-digit code',
    'auth.verify_signin': 'Verify & sign in',
    'auth.resend': 'Re-send code',
    'auth.resend_in': 'Re-send code in {sec}s',
    'home.search_groceries': 'Search groceries, essentials & more…',
    'home.search_food': "Search for 'Biryani', 'Pizza', 'Momos'…",
    'home.deliver_to': 'Deliver to',
    'home.shop_by_category': 'Shop by Category',
    'home.view_bag': 'View Bag',
    'home.express_delivery': 'Express 10-15 min delivery',
    'home.items_in_cart': '{count} items in cart',
    'home.ready_checkout': 'Ready to checkout',
    'home.checkout': 'Checkout',
    'home.see_all': 'See All',
  },
  'hi': {
    'lang.title': 'अपनी भाषा चुनें',
    'lang.subtitle': 'ऐप के लिए अपनी पसंदीदा भाषा चुनें। आप इसे कभी भी अकाउंट से बदल सकते हैं।',
    'lang.continue': 'जारी रखें',
    'lang.save': 'भाषा सेव करें',
    'lang.account_title': 'ऐप की भाषा',
    'lang.account_sub': 'डिस्प्ले भाषा बदलें',
    'nav.home': 'होम',
    'nav.categories': 'श्रेणियाँ',
    'nav.brands': 'ब्रांड्स',
    'nav.account': 'अकाउंट',
    'nav.food': 'खाना',
    'nav.deals': 'ऑफ़र्स',
    'nav.orders': 'ऑर्डर',
    'nav.ride': 'राइड व पार्सल',
    'nav.send': 'भेजें',
    'nav.rentals': 'रेंटल',
    'nav.trips': 'यात्राएं',
    'nav.services': 'सेवाएं',
    'nav.book': 'बुक करें',
    'nav.bookings': 'बुकिंग',
    'account.title': 'आपका अकाउंट',
    'account.hi': 'नमस्ते, {name}',
    'account.guest_sub': 'पते, ऑर्डर, वॉलेट और बुकिंग सिंक करने के लिए साइन इन करें।',
    'account.user_sub': 'प्रोफ़ाइल, वॉलेट और सेटिंग्स',
    'account.signin_cta': 'साइन इन / अकाउंट बनाएं',
    'account.wallet': 'वॉलेट बैलेंस',
    'account.addresses': 'सेव किए गए पते',
    'account.addresses_sub': 'डिलीवरी और पिकअप पते प्रबंधित करें',
    'account.orders': 'ऑर्डर और शिपमेंट',
    'account.orders_sub': 'लाइव ऑर्डर और पार्सल ट्रैक करें',
    'account.signout': 'साइन आउट',
    'account.signout_sub': 'इस डिवाइस से लॉग आउट करें',
    'account.signout_title': 'साइन आउट करें?',
    'account.signout_msg': 'आप इस डिवाइस से साइन आउट हो जाएंगे और आपका कार्ट खाली हो जाएगा।',
    'account.stay_signed_in': 'साइन इन रहें',
    'auth.welcome': 'वापसी पर स्वागत है',
    'auth.welcome_sub': 'अपने ऑर्डर, पते और वॉलेट प्रबंधित करने के लिए साइन इन करें।',
    'auth.email_tab': 'ईमेल और पासवर्ड',
    'auth.otp_tab': 'फ़ोन OTP',
    'auth.email_hint': 'ईमेल या फ़ोन नंबर',
    'auth.password_hint': 'पासवर्ड',
    'auth.phone_hint': 'मोबाइल नंबर',
    'auth.signin': 'साइन इन',
    'auth.send_code': 'कोड भेजें',
    'auth.new_here': 'नए यूज़र हैं?',
    'auth.create_account': 'नया अकाउंट बनाएं',
    'auth.otp_title': '6-अंकों का कोड',
    'auth.verify_signin': 'वेरिफाई और साइन इन करें',
    'auth.resend': 'कोड फिर भेजें',
    'auth.resend_in': '{sec} सेकंड में फिर भेजें',
    'home.search_groceries': 'किराना, ज़रूरी सामान और बहुत कुछ खोजें…',
    'home.search_food': "'बिरयानी', 'पिज़्ज़ा', 'मोमोज़' खोजें…",
    'home.deliver_to': 'डिलीवरी पता',
    'home.shop_by_category': 'श्रेणी के अनुसार खरीदें',
    'home.view_bag': 'बैग देखें',
    'home.express_delivery': '10-15 मिनट एक्सप्रेस डिलीवरी',
    'home.items_in_cart': 'कार्ट में {count} आइटम',
    'home.ready_checkout': 'चेकआउट के लिए तैयार',
    'home.checkout': 'चेकआउट',
    'home.see_all': 'सभी देखें',
  },
  'es': {
    'lang.title': 'Elige tu idioma',
    'lang.subtitle': 'Selecciona tu idioma preferido para la app. Puedes cambiarlo cuando quieras desde Cuenta.',
    'lang.continue': 'Continuar',
    'lang.save': 'Guardar idioma',
    'lang.account_title': 'Idioma de la app',
    'lang.account_sub': 'Cambiar idioma de pantalla',
    'nav.home': 'Inicio',
    'nav.categories': 'Categorías',
    'nav.brands': 'Marcas',
    'nav.account': 'Cuenta',
    'nav.food': 'Comida',
    'nav.deals': 'Ofertas',
    'nav.orders': 'Pedidos',
    'nav.ride': 'Viajes',
    'nav.send': 'Enviar',
    'nav.rentals': 'Alquiler',
    'nav.trips': 'Viajes',
    'nav.services': 'Servicios',
    'nav.book': 'Reservar',
    'nav.bookings': 'Reservas',
    'account.title': 'Tu cuenta',
    'account.hi': 'Hola, {name}',
    'account.guest_sub': 'Inicia sesión para sincronizar direcciones, pedidos y cartera.',
    'account.user_sub': 'Perfil, cartera y ajustes',
    'account.signin_cta': 'Iniciar sesión / Crear cuenta',
    'account.wallet': 'Saldo de cartera',
    'account.addresses': 'Direcciones guardadas',
    'account.addresses_sub': 'Administrar direcciones de entrega',
    'account.orders': 'Pedidos y envíos',
    'account.orders_sub': 'Rastrear pedidos en vivo',
    'account.signout': 'Cerrar sesión',
    'account.signout_sub': 'Salir de este dispositivo',
    'account.signout_title': '¿Cerrar sesión?',
    'account.signout_msg': 'Se cerrará tu sesión en este dispositivo y se vaciará tu carrito.',
    'account.stay_signed_in': 'Seguir conectado',
    'auth.welcome': 'Bienvenido de nuevo',
    'auth.welcome_sub': 'Inicia sesión para gestionar tus pedidos, direcciones y cartera.',
    'auth.email_tab': 'Correo y clave',
    'auth.otp_tab': 'OTP móvil',
    'auth.email_hint': 'Correo o teléfono',
    'auth.password_hint': 'Contraseña',
    'auth.phone_hint': 'Número móvil',
    'auth.signin': 'Iniciar sesión',
    'auth.send_code': 'Enviar código',
    'auth.new_here': '¿Nuevo aquí?',
    'auth.create_account': 'Crear una cuenta',
    'auth.otp_title': 'Código de 6 dígitos',
    'auth.verify_signin': 'Verificar e iniciar sesión',
    'auth.resend': 'Reenviar código',
    'auth.resend_in': 'Reenviar en {sec}s',
    'home.search_groceries': 'Buscar despensa, esenciales y más…',
    'home.search_food': "Buscar 'Pizza', 'Biryani', 'Tacos'…",
    'home.deliver_to': 'Entregar en',
    'home.shop_by_category': 'Comprar por categoría',
    'home.view_bag': 'Ver bolsa',
    'home.express_delivery': 'Entrega exprés en 10-15 min',
    'home.items_in_cart': '{count} artículos en carrito',
    'home.ready_checkout': 'Listo para pagar',
    'home.checkout': 'Pagar',
    'home.see_all': 'Ver todo',
  },
  'ur': {
    'lang.title': 'اپنی زبان منتخب کریں',
    'lang.subtitle': 'ایپ کے لیے اپنی پسندیدہ زبان منتخب کریں۔ آپ اسے اکاؤنٹ سے کسی بھی وقت بدل سکتے ہیں۔',
    'lang.continue': 'جاری رکھیں',
    'lang.save': 'زبان محفوظ کریں',
    'lang.account_title': 'ایپ کی زبان',
    'lang.account_sub': 'ڈسپلے زبان تبدیل کریں',
    'nav.home': 'ہوم',
    'nav.categories': 'کیٹیگریز',
    'nav.brands': 'برانڈز',
    'nav.account': 'اکاؤنٹ',
    'nav.food': 'کھانا',
    'nav.deals': 'ڈیلز',
    'nav.orders': 'آرڈرز',
    'nav.ride': 'رائیڈ و پارسل',
    'nav.send': 'بھیجیں',
    'nav.rentals': 'رینٹل',
    'nav.trips': 'سفر',
    'nav.services': 'سروسز',
    'nav.book': 'بک کریں',
    'nav.bookings': 'بکنگز',
    'account.title': 'آپ کا اکاؤنٹ',
    'account.hi': 'سلام، {name}',
    'account.guest_sub': 'پتے، آرڈرز اور والیٹ سنک کرنے کے لیے سائن ان کریں۔',
    'account.user_sub': 'پروفائل، والیٹ اور سیٹنگز',
    'account.signin_cta': 'سائن ان / اکاؤنٹ بنائیں',
    'account.wallet': 'والیٹ بیلنس',
    'account.addresses': 'محفوظ پتے',
    'account.addresses_sub': 'ڈلیوری پتے منظم کریں',
    'account.orders': 'آرڈرز اور شپمنٹس',
    'account.orders_sub': 'لائیو آرڈرز ٹریک کریں',
    'account.signout': 'سائن آؤٹ',
    'account.signout_sub': 'اس ڈیوائس سے لاگ آؤٹ کریں',
    'account.signout_title': 'سائن آؤٹ کریں؟',
    'account.signout_msg': 'آپ اس ڈیوائس سے سائن آؤٹ ہو جائیں گے اور کارٹ خالی ہو جائے گا۔',
    'account.stay_signed_in': 'سائن ان رہیں',
    'auth.welcome': 'خوش آمدید',
    'auth.welcome_sub': 'اپنے آرڈرز، پتے اور والیٹ کے لیے سائن ان کریں۔',
    'auth.email_tab': 'ای میل اور پاس ورڈ',
    'auth.otp_tab': 'فون OTP',
    'auth.email_hint': 'ای میل یا فون',
    'auth.password_hint': 'پاس ورڈ',
    'auth.phone_hint': 'موبائل نمبر',
    'auth.signin': 'سائن ان',
    'auth.send_code': 'کوڈ بھیجیں',
    'auth.new_here': 'نئے صارف ہیں؟',
    'auth.create_account': 'اکاؤنٹ بنائیں',
    'auth.otp_title': '6 ہندسوں کا کوڈ',
    'auth.verify_signin': 'تصدیق اور سائن ان',
    'auth.resend': 'کوڈ دوبارہ بھیجیں',
    'auth.resend_in': '{sec} سیکنڈ میں دوبارہ بھیجیں',
    'home.search_groceries': 'گروسری اور ضروری اشیاء تلاش کریں…',
    'home.search_food': 'بریانی، پیزا، موموز تلاش کریں…',
    'home.deliver_to': 'ڈلیوری پتہ',
    'home.shop_by_category': 'کیٹیگری کے مطابق خریداری',
    'home.view_bag': 'بیگ دیکھیں',
    'home.express_delivery': '10-15 منٹ ایکسپریس ڈلیوری',
    'home.items_in_cart': 'کارٹ میں {count} آئٹمز',
    'home.ready_checkout': 'چیک آؤٹ کے لیے تیار',
    'home.checkout': 'چیک آؤٹ',
    'home.see_all': 'سب دیکھیں',
  },
  'ar': {
    'lang.title': 'اختر لغتك',
    'lang.subtitle': 'اختر لغتك المفضلة للتطبيق. يمكنك تغييرها في أي وقت من الحساب.',
    'lang.continue': 'متابعة',
    'lang.save': 'حفظ اللغة',
    'lang.account_title': 'لغة التطبيق',
    'lang.account_sub': 'تغيير لغة العرض',
    'nav.home': 'الرئيسية',
    'nav.categories': 'الفئات',
    'nav.brands': 'العلامات',
    'nav.account': 'الحساب',
    'nav.food': 'طعام',
    'nav.deals': 'عروض',
    'nav.orders': 'الطلبات',
    'nav.ride': 'توصيل وطرود',
    'nav.send': 'إرسال',
    'nav.rentals': 'تأجير',
    'nav.trips': 'رحلات',
    'nav.services': 'خدمات',
    'nav.book': 'احجز',
    'nav.bookings': 'الحجوزات',
    'account.title': 'حسابك',
    'account.hi': 'مرحباً، {name}',
    'account.guest_sub': 'سجّل الدخول لمزامنة العناوين والطلبات والمحفظة.',
    'account.user_sub': 'الملف الشخصي والمحفظة والإعدادات',
    'account.signin_cta': 'تسجيل الدخول / إنشاء حساب',
    'account.wallet': 'رصيد المحفظة',
    'account.addresses': 'العناوين المحفوظة',
    'account.addresses_sub': 'إدارة عناوين التوصيل',
    'account.orders': 'الطلبات والشحنات',
    'account.orders_sub': 'تتبع الطلبات المباشرة',
    'account.signout': 'تسجيل الخروج',
    'account.signout_sub': 'الخروج من هذا الجهاز',
    'account.signout_title': 'تسجيل الخروج؟',
    'account.signout_msg': 'سيتم تسجيل خروجك من هذا الجهاز وإفراغ سلة التسوق.',
    'account.stay_signed_in': 'البقاء متصلاً',
    'auth.welcome': 'مرحباً بعودتك',
    'auth.welcome_sub': 'سجّل الدخول لإدارة طلباتك وعناوينك ومحفظتك.',
    'auth.email_tab': 'البريد وكلمة المرور',
    'auth.otp_tab': 'رمز الهاتف',
    'auth.email_hint': 'البريد أو الهاتف',
    'auth.password_hint': 'كلمة المرور',
    'auth.phone_hint': 'رقم الجوال',
    'auth.signin': 'تسجيل الدخول',
    'auth.send_code': 'إرسال الرمز',
    'auth.new_here': 'جديد هنا؟',
    'auth.create_account': 'إنشاء حساب',
    'auth.otp_title': 'رمز من 6 أرقام',
    'auth.verify_signin': 'تحقق وسجّل الدخول',
    'auth.resend': 'إعادة إرسال الرمز',
    'auth.resend_in': 'إعادة الإرسال خلال {sec}ث',
    'home.search_groceries': 'ابحث عن البقالة والاحتياجات اليومية…',
    'home.search_food': 'ابحث عن برياني، بيتزا، برجر…',
    'home.deliver_to': 'التوصيل إلى',
    'home.shop_by_category': 'تسوّق حسب الفئة',
    'home.view_bag': 'عرض السلة',
    'home.express_delivery': 'توصيل سريع خلال 10-15 دقيقة',
    'home.items_in_cart': '{count} عناصر في السلة',
    'home.ready_checkout': 'جاهز لإتمام الطلب',
    'home.checkout': 'إتمام الطلب',
    'home.see_all': 'عرض الكل',
  },
};

class LocalizationProvider extends ChangeNotifier {
  static const _kLangCode = 'v2_app_language';
  static const _kLangChosen = 'v2_language_chosen';

  String _languageCode = 'en';
  bool _hasChosenLanguage = false;
  bool _isRtl = false;
  bool _loading = false;
  List<SupportedLanguage> _languages = _bundledLanguages;
  Map<String, dynamic> _assetBundle = const {};
  Map<String, dynamic> _appBundle = const {};

  String get languageCode => _languageCode;
  bool get hasChosenLanguage => _hasChosenLanguage;
  bool get isRtl => _isRtl;
  bool get loading => _loading;
  List<SupportedLanguage> get languages => _languages;

  SupportedLanguage get currentLanguage => _languages.firstWhere(
    (l) => l.code == _languageCode,
    orElse: () => _languages.first,
  );

  Future<void> hydrate() async {
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString(_kLangCode)?.trim().toLowerCase();
    _hasChosenLanguage = prefs.getBool(_kLangChosen) ?? false;
    if (saved != null && saved.isNotEmpty) {
      _languageCode = saved;
    }
    ApiClient.languageCode = _languageCode;
    await _loadBundles(_languageCode);
    _syncRtl();
    // Refresh supported languages from backend in background without blocking startup
    _refreshRemoteLanguages();
  }

  Future<void> selectLanguage(
    String code, {
    bool markChosen = true,
  }) async {
    final normalized = code.trim().toLowerCase();
    _loading = true;
    notifyListeners();

    _languageCode = normalized;
    if (markChosen) _hasChosenLanguage = true;
    ApiClient.languageCode = normalized;

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kLangCode, normalized);
    if (markChosen) await prefs.setBool(_kLangChosen, true);

    await _loadBundles(normalized);
    _syncRtl();

    _loading = false;
    notifyListeners();
  }

  void _syncRtl() {
    _isRtl = currentLanguage.rtl || _languageCode == 'ar' || _languageCode == 'ur';
  }

  Future<void> _loadBundles(String code) async {
    _assetBundle = await _readJsonAsset('assets/i18n/$code.json') ??
        await _readJsonAsset('assets/i18n/en.json') ??
        const {};
    _appBundle = await _readJsonAsset('assets/i18n/app_$code.json') ??
        await _readJsonAsset('assets/i18n/app_en.json') ??
        const {};
  }

  Future<Map<String, dynamic>?> _readJsonAsset(String path) async {
    try {
      final raw = await rootBundle.loadString(path);
      final decoded = jsonDecode(raw);
      if (decoded is Map<String, dynamic>) return decoded;
    } catch (_) {}
    return null;
  }

  Future<void> _refreshRemoteLanguages() async {
    try {
      final res = await ApiClient.get('/languages');
      final rawList = (res['languages'] is List)
          ? res['languages'] as List
          : (res['data'] is Map && (res['data'] as Map)['languages'] is List)
          ? (res['data'] as Map)['languages'] as List
          : const [];
      final remote = rawList
          .whereType<Map>()
          .map(SupportedLanguage.fromJson)
          .where((l) => l.code.isNotEmpty)
          .toList();
      if (remote.isNotEmpty) {
        _languages = remote;
        _syncRtl();
        notifyListeners();
      }
    } catch (_) {}
  }

  /// Translates a dot-separated key (`nav.home`, `customer.profile.my_orders`, etc.)
  /// checking: 1) v2 core strings, 2) copied LocalGo `assets/i18n/{code}.json`,
  /// 3) `assets/i18n/app_{code}.json`, 4) English core fallback, 5) provided [fallback].
  String t(
    String key, {
    String? fallback,
    Map<String, String> params = const {},
  }) {
    final core = _v2CoreStrings[_languageCode]?[key];
    if (core != null && core.isNotEmpty) return _interpolate(core, params);

    final fromAsset = _lookup(_assetBundle, key) ?? _lookup(_appBundle, key);
    if (fromAsset != null && fromAsset.isNotEmpty) {
      return _interpolate(fromAsset, params);
    }

    final enCore = _v2CoreStrings['en']?[key];
    return _interpolate(fallback ?? enCore ?? key, params);
  }

  String? _lookup(Map<String, dynamic> map, String key) {
    if (map.isEmpty) return null;
    if (map.containsKey(key) && map[key] is String) return map[key] as String;
    dynamic cur = map;
    for (final seg in key.split('.')) {
      if (cur is Map && cur.containsKey(seg)) {
        cur = cur[seg];
      } else {
        return null;
      }
    }
    return cur is String ? cur : null;
  }

  String _interpolate(String text, Map<String, String> params) {
    var out = text;
    params.forEach((k, v) {
      out = out.replaceAll('{$k}', v);
    });
    return out;
  }
}

extension L10nContext on BuildContext {
  LocalizationProvider get l10n => watch<LocalizationProvider>();

  String tr(
    String key, {
    String? fallback,
    Map<String, String> params = const {},
  }) => watch<LocalizationProvider>().t(key, fallback: fallback, params: params);

  String trRead(
    String key, {
    String? fallback,
    Map<String, String> params = const {},
  }) => read<LocalizationProvider>().t(key, fallback: fallback, params: params);
}
