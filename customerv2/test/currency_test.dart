import 'package:flutter_test/flutter_test.dart';
import 'package:customerv2/core/app_theme.dart';

void main() {
  test('money follows the admin currency (symbol + decimals)', () {
    AppCurrency.apply({
      'currency_symbol': '\$',
      'currency_code': 'usd',
      'currency_decimals': 3,
    });
    expect(AppTheme.formatMoney(5), '\$5');
    expect(AppTheme.formatMoney(5.5), '\$5.500');
    expect(AppCurrency.code, 'USD');
    // a garbled symbol from the server is ignored
    AppCurrency.apply({'currency_symbol': 'â‚¹'});
    expect(AppCurrency.symbol, '\$');
    AppCurrency.apply({'currency_symbol': '₹', 'currency_decimals': 2});
    expect(AppTheme.formatMoney(9.5), '₹9.50');
  });

  test('mobile numbers get the admin country code', () {
    AppRegion.apply({'default_mobile_country_code': '+971'});
    expect(AppRegion.dialCode, '+971');
    expect(AppRegion.withCode('050 123 4567'), '+971501234567');
    expect(AppRegion.withCode('971501234567'), '+971501234567');
    expect(AppRegion.withCode('+919876543210'), '+919876543210');
    AppRegion.apply({'default_mobile_country_code': '+91'});
    expect(AppRegion.withCode('98765 43210'), '+919876543210');
  });
}
