part of '../ride_screens.dart';

/// Favourite places, stored on the device.
class _SavedPlaces {
  static const _key = 'ride_saved_places';

  static Future<List<RidePlace>> load() async {
    final p = await SharedPreferences.getInstance();
    final out = <RidePlace>[];
    for (final s in p.getStringList(_key) ?? const <String>[]) {
      try {
        out.add(
          RidePlace.fromJson(Map<String, dynamic>.from(jsonDecode(s) as Map)),
        );
      } catch (_) {}
    }
    return out;
  }

  static Future<List<RidePlace>> toggle(RidePlace place) async {
    final list = await load();
    final i = list.indexWhere((e) => e.sameAs(place));
    if (i >= 0) {
      list.removeAt(i);
    } else {
      list.insert(0, place);
    }
    final p = await SharedPreferences.getInstance();
    await p.setStringList(
      _key,
      list.take(20).map((e) => jsonEncode(e.toJson())).toList(),
    );
    return list;
  }
}
