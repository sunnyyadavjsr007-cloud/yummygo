import 'dart:async';
import 'dart:convert';

import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';

/// One saved entry: a JSON body (or any text), the ETag it came with, and when it was fetched.
class CacheEntry {
  const CacheEntry({
    required this.value,
    required this.etag,
    required this.fetchedAt,
  });

  final String value;
  final String? etag;
  final DateTime fetchedAt;

  Duration get age => DateTime.now().difference(fetchedAt);

  Map<String, dynamic>? get json {
    try {
      final d = jsonDecode(value);
      return d is Map<String, dynamic> ? d : null;
    } catch (_) {
      return null;
    }
  }
}

/// Small structured on-device store (SQLite): saved API responses so screens can show the last known data
/// instantly, plus persisted app state such as the cart.
///
/// Every row belongs to a [scope] ('public' for responses everyone gets, 'user:{id}' for one account), so
/// accounts never see each other's data and a logout can wipe exactly that account's rows.
class ApiCache {
  ApiCache._();

  static Database? _db;
  static Future<Database>? _opening;

  static Future<Database> _open() async {
    try {
      return await (_opening ??= _create());
    } catch (e) {
      _opening =
          null; // allow a later retry; callers treat a failed open as "nothing saved"
      rethrow;
    }
  }

  static Future<Database> _create() {
    return () async {
      final dir = await getDatabasesPath();
      final db = await openDatabase(
        p.join(dir, 'hyperdash_cache.db'),
        version: 2,
        onCreate: (d, _) async {
          await d.execute(
            'CREATE TABLE kv (scope TEXT NOT NULL, k TEXT NOT NULL, v TEXT NOT NULL, etag TEXT, fetched_at INTEGER NOT NULL, PRIMARY KEY (scope, k))',
          );
          await _createCatalog(d);
        },
        onUpgrade: (d, from, to) async {
          if (from < 2) await _createCatalog(d);
        },
      );
      _db = db;
      return db;
    }();
  }

  /// Local copy of the catalogue (products, categories, brands, stores) kept up to date by SyncManager.
  static Future<void> _createCatalog(Database d) async {
    await d.execute(
      'CREATE TABLE entities (entity TEXT NOT NULL, id INTEGER NOT NULL, name TEXT, svc TEXT, json TEXT NOT NULL, PRIMARY KEY (entity, id))',
    );
    await d.execute(
      'CREATE INDEX idx_entities_name ON entities (entity, name)',
    );
    await d.execute(
      'CREATE TABLE sync_state (k TEXT PRIMARY KEY, v TEXT NOT NULL)',
    );
  }

  static Future<Database> database() =>
      _db != null ? Future.value(_db!) : _open();

  static Future<CacheEntry?> read(String scope, String key) async {
    try {
      final db = _db ?? await _open();
      final rows = await db.query(
        'kv',
        where: 'scope = ? AND k = ?',
        whereArgs: [scope, key],
        limit: 1,
      );
      if (rows.isEmpty) return null;
      final r = rows.first;
      return CacheEntry(
        value: r['v'] as String,
        etag: r['etag'] as String?,
        fetchedAt: DateTime.fromMillisecondsSinceEpoch(r['fetched_at'] as int),
      );
    } catch (_) {
      return null;
    }
  }

  static Future<void> write(
    String scope,
    String key,
    String value, {
    String? etag,
  }) async {
    try {
      final db = _db ?? await _open();
      await db.insert('kv', {
        'scope': scope,
        'k': key,
        'v': value,
        'etag': etag,
        'fetched_at': DateTime.now().millisecondsSinceEpoch,
      }, conflictAlgorithm: ConflictAlgorithm.replace);
    } catch (_) {}
  }

  /// The server said "unchanged" (304): keep the body, restart its freshness clock.
  static Future<void> touch(String scope, String key) async {
    try {
      final db = _db ?? await _open();
      await db.update(
        'kv',
        {'fetched_at': DateTime.now().millisecondsSinceEpoch},
        where: 'scope = ? AND k = ?',
        whereArgs: [scope, key],
      );
    } catch (_) {}
  }

  static Future<void> remove(String scope, String key) async {
    try {
      final db = _db ?? await _open();
      await db.delete(
        'kv',
        where: 'scope = ? AND k = ?',
        whereArgs: [scope, key],
      );
    } catch (_) {}
  }

  /// Wipes everything saved for one account (logout) or for the shared scope.
  static Future<void> clearScope(String scope) async {
    try {
      final db = _db ?? await _open();
      await db.delete('kv', where: 'scope = ?', whereArgs: [scope]);
    } catch (_) {}
  }

  /// Drops entries nobody has refreshed for [maxAge] (housekeeping at startup).
  static Future<void> prune({
    Duration maxAge = const Duration(days: 14),
  }) async {
    try {
      final db = _db ?? await _open();
      await db.delete(
        'kv',
        where: "scope = 'public' AND fetched_at < ?",
        whereArgs: [DateTime.now().subtract(maxAge).millisecondsSinceEpoch],
      );
    } catch (_) {}
  }
}
