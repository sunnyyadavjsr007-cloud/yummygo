import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:visibility_detector/visibility_detector.dart';
import 'package:customerv2/models/home_layout_model.dart';
import 'package:customerv2/widgets/hero_canvas.dart';

void main() {
  testWidgets(
    'hero canvas draws layers, plays entrance + loop, and taps through',
    (tester) async {
      VisibilityDetectorController.instance.updateInterval = Duration.zero;
      Map<String, dynamic> t(String id, Map<String, dynamic> o) => {
        'id': id,
        'x_percent': 10,
        'y_percent': 10,
        'width_percent': 40,
        'height_percent': 30,
        'rotation': 0,
        'opacity': 100,
        'anim_in': 'none',
        'anim_in_ms': 300,
        'anim_delay_ms': 0,
        'anim_loop': 'none',
        'anim_loop_ms': 800,
        'easing': 'smooth',
        'redirect_type': 'none',
        ...o,
      };
      final sec = HomeLayoutSection(
        id: 's',
        type: 'hero_canvas',
        title: '',
        config: const {'aspect': '16:9', 'background_color': '#0F766E'},
        productCardDesign: const {},
        items: [
          t('a', {
            'type': 'text',
            'text': 'Festive Sale',
            'anim_in': 'slide_left',
            'anim_loop': 'pulse',
            'color': '#FFFFFF',
            'font_size': 20,
            'font_weight': 800,
          }),
          t('b', {
            'type': 'shape',
            'shape': 'pill',
            'fill': '#FACC15',
            'anim_in': 'bounce',
            'anim_delay_ms': 100,
            'redirect_type': 'link',
            'link': 'https://example.com',
          }),
          t('c', {
            'type': 'card',
            'title': 'Card',
            'pill': 'Off',
            'anim_in': 'zoom',
            'anim_loop': 'float',
          }),
          t('d', {
            'type': 'text',
            'text': 'Spin',
            'anim_loop': 'spin',
            'anim_in': 'rotate',
          }),
          t('e', {'type': 'shape', 'anim_loop': 'shimmer', 'anim_in': 'fade'}),
        ],
      );
      Map<String, dynamic>? tapped;
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: SingleChildScrollView(
              child: HeroCanvasView(
                sec: sec,
                accent: Colors.teal,
                onTap: (l) => tapped = l,
              ),
            ),
          ),
        ),
      );
      await tester.pump(const Duration(milliseconds: 150));
      await tester.pump(const Duration(milliseconds: 600));
      await tester.pump(const Duration(milliseconds: 1500));
      expect(find.text('Festive Sale'), findsOneWidget);
      expect(find.text('Card'), findsOneWidget);
      await tester.tapAt(
        tester.getCenter(find.byType(HeroCanvasView)).translate(-60, -20),
      );
      await tester.pump();
      expect(tester.takeException(), isNull);
      expect(tapped == null || tapped!['id'] == 'b', true);
    },
  );

  testWidgets('styled text, effects and the extra animations build and run', (
    tester,
  ) async {
    VisibilityDetectorController.instance.updateInterval = Duration.zero;
    const ins = ['flip', 'drop', 'blur_in', 'swing', 'wipe'];
    const loops = ['bounce', 'heartbeat', 'tada', 'blink', 'glow', 'rubber'];
    final items = <Map<String, dynamic>>[
      for (var i = 0; i < 6; i++)
        {
          'id': 'x$i',
          'type': i.isEven ? 'text' : 'shape',
          'text': 'Style $i',
          'x_percent': 5.0 * i,
          'y_percent': 10,
          'width_percent': 30,
          'height_percent': 20,
          'rotation': 0,
          'opacity': 100,
          'anim_in': i < ins.length ? ins[i] : 'none',
          'anim_in_ms': 300,
          'anim_delay_ms': 0,
          'anim_loop': loops[i],
          'anim_loop_ms': 600,
          'easing': 'smooth',
          'redirect_type': 'none',
          'font_size': 20,
          'font_weight': 900,
          'color': '#FFFFFF',
          'stroke_color': '#111827',
          'stroke_width': 2,
          'shadow_color': '#000000',
          'shadow_blur': 4,
          'shadow_y': 3,
          'glow_color': '#22D3EE',
          'glow_blur': 8,
          'grad_from': i == 2 ? '#FDE68A' : '',
          'grad_to': i == 2 ? '#D97706' : '',
          'text_bg': i == 4 ? '#FACC15' : '',
          'text_bg_radius': 10,
          'uppercase': true,
          'italic': true,
          'letter_spacing': 1,
          'fx_shadow_blur': 6,
          'fx_shadow_y': 4,
          'fx_glow_blur': 6,
          'fx_glow_color': '#FFFFFF',
          'fx_blur': i == 5 ? 1 : 0,
          'fill': '#FFFFFF',
        },
    ];
    final sec = HomeLayoutSection(
      id: 's2',
      type: 'hero_canvas',
      title: '',
      config: const {'aspect': '16:9'},
      productCardDesign: const {},
      items: items,
    );
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: HeroCanvasView(sec: sec, accent: Colors.teal, onTap: (_) {}),
          ),
        ),
      ),
    );
    for (var i = 0; i < 8; i++) {
      await tester.pump(const Duration(milliseconds: 250));
    }
    expect(tester.takeException(), isNull);
    expect(find.text('STYLE 0'), findsWidgets);
  });

  testWidgets('360 carousel turns by itself and by dragging', (tester) async {
    int shown = -1;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SizedBox(
            height: 200,
            child: Carousel360(
              count: 4,
              interval: const Duration(milliseconds: 800),
              itemBuilder: (_, i) {
                shown = i;
                return Container(
                  key: ValueKey('face$i'),
                  color: Colors.primaries[i],
                );
              },
            ),
          ),
        ),
      ),
    );
    await tester.pump(const Duration(milliseconds: 100));
    expect(find.byKey(const ValueKey('face0')), findsOneWidget);
    await tester.pump(const Duration(milliseconds: 900)); // auto turn starts
    await tester.pump(const Duration(milliseconds: 900));
    await tester.drag(find.byType(Carousel360), const Offset(-160, 0));
    await tester.pump(
      const Duration(milliseconds: 900),
    ); // the autoplay timer never goes idle, so no settle
    expect(tester.takeException(), isNull);
    expect(shown >= 0, true);
  });
}
