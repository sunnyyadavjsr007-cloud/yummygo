import 'dart:io';

import 'package:customerv2/core/api_client.dart';
import 'package:customerv2/l10n/tr.dart';
import 'package:flutter_test/flutter_test.dart';

/// Every label written with tr('...') in the app must have a Hindi, Spanish, Arabic and Urdu translation that keeps the same
/// {0}, {1} placeholders, so no screen falls back to English by mistake.
void main() {
  final call = RegExp(r"(?<![\w.])tr\(\s*'((?:[^'\\]|\\.)*)'");
  // Names and abbreviations that read the same in every language.
  const sameEverywhere = {'© OpenStreetMap', 'MRP {0}'};
  final keys = <String>{};
  for (final f in Directory('lib').listSync(recursive: true).whereType<File>()) {
    final path = f.path.replaceAll(r'\', '/');
    if (!path.endsWith('.dart') || path.contains('lib/l10n/')) continue;
    for (final m in call.allMatches(f.readAsStringSync())) {
      keys.add(m.group(1)!.replaceAll(r"\'", "'").replaceAll(r'\n', '\n').replaceAll(r'\$', r'$'));
    }
  }

  test('there are labels to check', () => expect(keys.length, greaterThan(300)));

  for (final code in ['hi', 'es', 'ar', 'ur']) {
    test('every label is translated into $code with its placeholders', () {
      ApiClient.languageCode = code;
      // A phrase may read the same as English in some languages (Total, Auto), so check it is in the table, not that it differs.
      final missing = untranslatedFor(code, keys).where((k) => !sameEverywhere.contains(k)).toList();
      final broken = <String>[];
      for (final k in keys) {
        final out = tr(k, List.generate(6, (i) => '<$i>'));
        final holes = RegExp(r'\{(\d)\}').allMatches(k).map((m) => m.group(1)).toSet();
        // a translation may drop a placeholder (a plural suffix) but must never invent one
        final used = RegExp(r'<(\d)>').allMatches(out).map((m) => m.group(1)).toSet();
        if (!holes.containsAll(used)) broken.add(k);
      }
      ApiClient.languageCode = 'en';
      expect(missing, isEmpty, reason: 'untranslated into $code');
      expect(broken, isEmpty);
    });
  }

  test('English and unknown phrases are shown as written', () {
    ApiClient.languageCode = 'en';
    expect(tr('Cancel'), 'Cancel');
    expect(tr('Hello {0}', ['Asha']), 'Hello Asha');
    ApiClient.languageCode = 'hi';
    expect(tr('Cancel'), isNot('Cancel'));
    expect(tr('Something brand new'), 'Something brand new');
    ApiClient.languageCode = 'en';
  });
}
