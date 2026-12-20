import 'dart:convert';

import 'package:sqflite/sqflite.dart';

import 'api_cache.dart';

/// The phone's own copy of the catalogue (products, categories, brands, stores), filled by SyncManager.
/// Lets screens read and search without the network.
class LocalCatalog {
  LocalCatalog._();

  static const _entities = ['categories', 'brands', 'stores', 'products'];

  /// Applies one sync page atomically: upserts and deletions together with the new cursor, so an interrupted
  /// sync never leaves the cursor ahead of the data.
  static Future<void> apply({
    required Map<String, dynamic> upserts,
    required Map<String, dynamic> deleted,
    required String cursor,
    bool reset = false,
  }) async {
    final db = await ApiCache.database();
    await db.transaction((txn) async {
      if (reset) await txn.delete('entities');
      final batch = txn.batch();
      for (final e in _entities) {
        for (final row in (upserts[e] as List? ?? const [])) {
          if (row is! Map) continue;
          final id = (row['id'] as num?)?.toInt();
          if (id == null) continue;
          batch.insert('entities', {
            'entity': e,
            'id': id,
            'name': (row['name'] ?? '').toString().toLowerCase(),
            'svc': row['service_type']?.toString(),
            'json': jsonEncode(row),
          }, conflictAlgorithm: ConflictAlgorithm.replace);
        }
        for (final id in (deleted[e] as List? ?? const [])) {
          batch.delete(
            'entities',
            where: 'entity = ? AND id = ?',
            whereArgs: [e, id],
          );
        }
      }
      batch.insert('sync_state', {
        'k': 'cursor',
        'v': cursor,
      }, conflictAlgorithm: ConflictAlgorithm.replace);
      await batch.commit(noResult: true);
    });
  }

  static Future<String> cursor() async {
    final db = await ApiCache.database();
    final r = await db.query(
      'sync_state',
      where: 'k = ?',
      whereArgs: ['cursor'],
      limit: 1,
    );
    return r.isEmpty ? '' : r.first['v'] as String;
  }

  static Future<int> count(String entity) async {
    final db = await ApiCache.database();
    return Sqflite.firstIntValue(
          await db.rawQuery('SELECT COUNT(*) FROM entities WHERE entity = ?', [
            entity,
          ]),
        ) ??
        0;
  }

  static Future<List<Map<String, dynamic>>> products(
    String query, {
    String? serviceType,
    int limit = 40,
  }) async {
    final db = await ApiCache.database();
    final q = query.trim().toLowerCase();
    final rows = await db.query(
      'entities',
      where:
          "entity = 'products'${q.isEmpty ? '' : ' AND name LIKE ?'}${serviceType == null ? '' : ' AND svc = ?'}",
      whereArgs: [if (q.isNotEmpty) '%$q%', ?serviceType],
      orderBy: 'name',
      limit: limit,
    );
    return [
      for (final r in rows)
        jsonDecode(r['json'] as String) as Map<String, dynamic>,
    ];
  }

  static Future<List<Map<String, dynamic>>> list(
    String entity, {
    int limit = 200,
  }) async {
    final db = await ApiCache.database();
    final rows = await db.query(
      'entities',
      where: 'entity = ?',
      whereArgs: [entity],
      orderBy: 'name',
      limit: limit,
    );
    return [
      for (final r in rows)
        jsonDecode(r['json'] as String) as Map<String, dynamic>,
    ];
  }
}
