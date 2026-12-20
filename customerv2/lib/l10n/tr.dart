import '../core/api_client.dart';
import 'phrases_ar.dart';
import 'phrases_es.dart';
import 'phrases_hi.dart';
import 'phrases_ur.dart';

const Map<String, Map<String, String>> _phrases = {
  'hi': phrasesHi,
  'es': phrasesEs,
  'ar': phrasesAr,
  'ur': phrasesUr,
};

/// Translates an on-screen English label into the customer's language.
///
/// The English text is the key. `{0}`, `{1}` stand for values filled in from [args], so a sentence keeps its word order
/// in every language. English, and any phrase not yet translated, is shown as written.
String tr(String en, [List<Object?> args = const []]) {
  final table = _phrases[ApiClient.languageCode];
  var out = table?[en] ?? en;
  for (var i = 0; i < args.length; i++) {
    out = out.replaceAll('{$i}', '${args[i]}');
  }
  return out;
}

/// Phrases still shown in English for a language (used by the translation test).
List<String> untranslatedFor(String code, Iterable<String> keys) {
  final table = _phrases[code] ?? const {};
  return [for (final k in keys) if (!table.containsKey(k)) k];
}
