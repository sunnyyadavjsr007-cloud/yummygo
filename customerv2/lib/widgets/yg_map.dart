import 'dart:async';
import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart' show Factory;
import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';

export 'package:google_maps_flutter/google_maps_flutter.dart' show LatLng, LatLngBounds;

/// Great-circle distance in kilometres.
double kmBetweenPoints(LatLng a, LatLng b) {
  const r = 6371.0088;
  double rad(double d) => d * math.pi / 180;
  final dLat = rad(b.latitude - a.latitude);
  final dLng = rad(b.longitude - a.longitude);
  final h =
      math.pow(math.sin(dLat / 2), 2) +
      math.cos(rad(a.latitude)) *
          math.cos(rad(b.latitude)) *
          math.pow(math.sin(dLng / 2), 2);
  return 2 * r * math.asin(math.min(1, math.sqrt(h)));
}

/// A pin drawn on the map: a coloured disc with an icon, or a plain dot with a soft halo.
class YgMarker {
  const YgMarker({
    required this.id,
    required this.point,
    this.icon,
    this.color = const Color(0xFF16A34A),
    this.size = 30,
    this.dot = false,
    this.pin = false,
  });

  final String id;
  final LatLng point;
  final IconData? icon;
  final Color color;
  final double size;

  /// Green-dot-with-halo look (current location / pickup).
  final bool dot;

  /// Draw [icon] as a bare glyph (teardrop style) instead of inside a disc.
  final bool pin;

  String get _key =>
      '${icon?.codePoint}|${icon?.fontFamily}|${color.toARGB32()}|$size|$dot|$pin';
}

class YgPolyline {
  const YgPolyline({
    required this.points,
    this.color = const Color(0xFF16A34A),
    this.width = 4,
  });
  final List<LatLng> points;
  final Color color;
  final int width;
}

/// Thin handle so screens can move the camera without touching google_maps_flutter directly.
class YgMapController {
  GoogleMapController? _c;
  final List<Future<void> Function(GoogleMapController)> _queued = [];

  void _attach(GoogleMapController c) {
    _c = c;
    for (final q in _queued) {
      q(c);
    }
    _queued.clear();
  }

  void _run(Future<void> Function(GoogleMapController) fn) {
    final c = _c;
    if (c == null) {
      _queued.add(fn);
    } else {
      fn(c);
    }
  }

  void move(LatLng target, double zoom) => _run(
    (c) => c.animateCamera(CameraUpdate.newLatLngZoom(target, zoom)),
  );

  void fit(List<LatLng> points, {double padding = 60}) {
    if (points.isEmpty) return;
    if (points.length == 1) {
      move(points.first, 15);
      return;
    }
    var minLat = points.first.latitude, maxLat = minLat;
    var minLng = points.first.longitude, maxLng = minLng;
    for (final p in points) {
      minLat = math.min(minLat, p.latitude);
      maxLat = math.max(maxLat, p.latitude);
      minLng = math.min(minLng, p.longitude);
      maxLng = math.max(maxLng, p.longitude);
    }
    if (maxLat - minLat < 1e-5 && maxLng - minLng < 1e-5) {
      move(points.first, 16);
      return;
    }
    final b = LatLngBounds(
      southwest: LatLng(minLat, minLng),
      northeast: LatLng(maxLat, maxLng),
    );
    _run((c) async {
      try {
        await c.animateCamera(CameraUpdate.newLatLngBounds(b, padding));
      } catch (_) {
        // Map not laid out yet: fall back to the centre of the box.
        await c.animateCamera(
          CameraUpdate.newLatLngZoom(
            LatLng((minLat + maxLat) / 2, (minLng + maxLng) / 2),
            13,
          ),
        );
      }
    });
  }

  void dispose() {
    _c?.dispose();
    _c = null;
  }
}

final Map<String, BitmapDescriptor> _iconCache = {};

Future<BitmapDescriptor> _renderMarker(YgMarker m, double dpr) async {
  final cached = _iconCache[m._key];
  if (cached != null) return cached;
  final box = m.dot ? m.size : m.size + 6;
  final px = (box * dpr).ceil();
  final rec = ui.PictureRecorder();
  final canvas = Canvas(rec);
  canvas.scale(dpr);
  final c = Offset(box / 2, box / 2);
  if (m.dot) {
    canvas.drawCircle(c, box / 2, Paint()..color = m.color.withValues(alpha: 0.2));
    canvas.drawCircle(c, box * 0.27, Paint()..color = Colors.white);
    canvas.drawCircle(c, box * 0.2, Paint()..color = m.color);
  } else if (m.pin && m.icon != null) {
    _paintGlyph(canvas, m.icon!, m.color, box, c);
  } else {
    canvas.drawCircle(
      c.translate(0, 1),
      box / 2 - 2,
      Paint()
        ..color = Colors.black26
        ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 2),
    );
    canvas.drawCircle(c, box / 2 - 2, Paint()..color = Colors.white);
    canvas.drawCircle(c, box / 2 - 4, Paint()..color = m.color);
    if (m.icon != null) {
      _paintGlyph(canvas, m.icon!, Colors.white, box * 0.62, c);
    }
  }
  final img = await rec.endRecording().toImage(px, px);
  final data = await img.toByteData(format: ui.ImageByteFormat.png);
  final bmp = BitmapDescriptor.bytes(
    data!.buffer.asUint8List(),
    imagePixelRatio: dpr,
    width: box,
    height: box,
  );
  _iconCache[m._key] = bmp;
  return bmp;
}

void _paintGlyph(Canvas canvas, IconData icon, Color color, double size, Offset c) {
  final tp = TextPainter(
    textDirection: TextDirection.ltr,
    text: TextSpan(
      text: String.fromCharCode(icon.codePoint),
      style: TextStyle(
        fontSize: size,
        fontFamily: icon.fontFamily,
        package: icon.fontPackage,
        color: color,
      ),
    ),
  )..layout();
  tp.paint(canvas, c - Offset(tp.width / 2, tp.height / 2));
}

/// Google Map used across the customer app (replaces the old OpenStreetMap tiles).
class YgMap extends StatefulWidget {
  const YgMap({
    super.key,
    required this.initialCenter,
    this.initialZoom = 14,
    this.markers = const [],
    this.polylines = const [],
    this.interactive = true,
    this.controller,
    this.onUserMove,
    this.onUserMoveEnd,
    this.onTap,
    this.onReady,
    this.padding = EdgeInsets.zero,
  });

  final LatLng initialCenter;
  final double initialZoom;
  final List<YgMarker> markers;
  final List<YgPolyline> polylines;

  /// false = a static preview (no gestures).
  final bool interactive;
  final YgMapController? controller;

  /// Called with the map centre while the user drags the map.
  final ValueChanged<LatLng>? onUserMove;
  final ValueChanged<LatLng>? onUserMoveEnd;
  final ValueChanged<LatLng>? onTap;
  final VoidCallback? onReady;

  /// Keeps the camera clear of overlays (bottom sheets, top chips).
  final EdgeInsets padding;

  @override
  State<YgMap> createState() => _YgMapState();
}

class _YgMapState extends State<YgMap> {
  final Map<String, BitmapDescriptor> _icons = {};
  bool _byUser = false;
  LatLng? _center;
  double _dpr = 2;

  @override
  void initState() {
    super.initState();
    _center = widget.initialCenter;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _dpr = MediaQuery.devicePixelRatioOf(context);
    _loadIcons();
  }

  @override
  void didUpdateWidget(YgMap old) {
    super.didUpdateWidget(old);
    _loadIcons();
  }

  Future<void> _loadIcons() async {
    var changed = false;
    for (final m in widget.markers) {
      if (_icons.containsKey(m._key)) continue;
      try {
        _icons[m._key] = await _renderMarker(m, _dpr);
        changed = true;
      } catch (_) {}
    }
    if (changed && mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final markers = <Marker>{
      for (final m in widget.markers)
        Marker(
          markerId: MarkerId(m.id),
          position: m.point,
          icon: _icons[m._key] ?? BitmapDescriptor.defaultMarker,
          anchor: (m.pin && !m.dot) ? const Offset(0.5, 0.9) : const Offset(0.5, 0.5),
          consumeTapEvents: true,
        ),
    };
    final lines = <Polyline>{
      for (var i = 0; i < widget.polylines.length; i++)
        Polyline(
          polylineId: PolylineId('l$i'),
          points: widget.polylines[i].points,
          color: widget.polylines[i].color,
          width: widget.polylines[i].width,
          startCap: Cap.roundCap,
          endCap: Cap.roundCap,
          jointType: JointType.round,
        ),
    };
    final interactive = widget.interactive;
    return GoogleMap(
      initialCameraPosition: CameraPosition(
        target: widget.initialCenter,
        zoom: widget.initialZoom,
      ),
      padding: widget.padding,
      onMapCreated: (c) {
        widget.controller?._attach(c);
        widget.onReady?.call();
      },
      markers: markers,
      polylines: lines,
      scrollGesturesEnabled: interactive,
      zoomGesturesEnabled: interactive,
      rotateGesturesEnabled: false,
      tiltGesturesEnabled: false,
      zoomControlsEnabled: false,
      mapToolbarEnabled: false,
      myLocationButtonEnabled: false,
      compassEnabled: false,
      onTap: widget.onTap,
      // Lets the map win drag gestures inside scroll views (home page hero, bottom sheets).
      gestureRecognizers: interactive
          ? <Factory<OneSequenceGestureRecognizer>>{
              Factory<OneSequenceGestureRecognizer>(
                () => EagerGestureRecognizer(),
              ),
            }
          : const <Factory<OneSequenceGestureRecognizer>>{},
      onCameraMoveStarted: () => _byUser = true,
      onCameraMove: (p) {
        _center = p.target;
        if (_byUser) widget.onUserMove?.call(p.target);
      },
      onCameraIdle: () {
        if (_byUser && _center != null) widget.onUserMoveEnd?.call(_center!);
        _byUser = false;
      },
    );
  }
}
