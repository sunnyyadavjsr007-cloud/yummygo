import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../theme/foodflow_theme.dart';

/// Smooth, responsive slide-to-confirm control for order status & completion:
/// - Clean rounded pill track with hairline accent border (zero left-edge block artifact at rest)
/// - Immediate drag capture (`DragStartBehavior.down`), 72% threshold + rightward fling support,
///   and `onHorizontalDragCancel` recovery so it never freezes mid-track
/// - Smoothly fills with brand gradient as the knob travels, fading out the resting label
///   and fading in white "Release to confirm" text when armed
/// - GPU-composited `RepaintBoundary` shimmer that pauses during drag/loading
class SwipeToConfirm extends StatefulWidget {
  const SwipeToConfirm({
    super.key,
    required this.label,
    required this.onConfirmed,
    this.confirmedLabel = 'Confirming…',
    this.loading = false,
    this.enabled = true,
    this.accent,
    this.icon = Icons.chevron_right_rounded,
    this.height = 58,
  });

  final String label;
  final String confirmedLabel;
  final Future<void> Function() onConfirmed;
  final bool loading;
  final bool enabled;
  final Color? accent;
  final IconData icon;
  final double height;

  @override
  State<SwipeToConfirm> createState() => _SwipeToConfirmState();
}

class _SwipeToConfirmState extends State<SwipeToConfirm>
    with TickerProviderStateMixin {
  static const double _confirmThreshold = 0.72;

  double _progress = 0.0;
  bool _armed = false;
  bool _confirmed = false;
  bool _dragging = false;

  late final AnimationController _settle = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 260),
  )..addListener(() {
      if (mounted) {
        setState(() => _progress = _settleAnim.value);
      }
    });
  Animation<double> _settleAnim = const AlwaysStoppedAnimation<double>(0);

  late final AnimationController _shine = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1800),
  )..repeat();

  Color get _c1 => widget.accent ?? foodflow.success;
  Color get _c2 => Color.lerp(_c1, Colors.white, 0.16) ?? _c1;

  Gradient get _gradient => LinearGradient(
        begin: Alignment.centerLeft,
        end: Alignment.centerRight,
        colors: [_c1, _c2],
      );

  bool get _interactive => widget.enabled && !widget.loading && !_confirmed;

  @override
  void dispose() {
    _settle.dispose();
    _shine.dispose();
    super.dispose();
  }

  void _settleTo(double target, {Curve curve = Curves.easeOutCubic}) {
    _settleAnim = Tween<double>(begin: _progress, end: target)
        .animate(CurvedAnimation(parent: _settle, curve: curve));
    _settle.forward(from: 0);
  }

  Future<void> _fire() async {
    if (_confirmed) return;
    setState(() {
      _confirmed = true;
      _dragging = false;
    });
    _settleTo(1.0, curve: Curves.easeOutCubic);
    HapticFeedback.mediumImpact();
    try {
      await widget.onConfirmed();
    } finally {
      if (mounted) {
        setState(() {
          _confirmed = false;
          _armed = false;
        });
        _settleTo(0.0);
      }
    }
  }

  void _cancelDrag() {
    if (!_dragging && _progress == 0) return;
    setState(() {
      _dragging = false;
      _armed = false;
    });
    _settleTo(0.0);
  }

  @override
  Widget build(BuildContext context) {
    final h = widget.height;
    const pad = 5.0;
    final knob = h - pad * 2;
    final radius = BorderRadius.circular(h / 2);

    return LayoutBuilder(
      builder: (context, c) {
        final maxTravel =
            (c.maxWidth - knob - pad * 2).clamp(1.0, double.infinity);
        final clamped = _progress.clamp(0.0, 1.0);
        final x = pad + maxTravel * clamped;
        final ready = clamped >= _confirmThreshold;

        // Resting label fades out cleanly by 45% travel; armed white label fades in after 52%.
        final restingFade = (1.0 - clamped * 2.3).clamp(0.0, 1.0);
        final armedFade = ((clamped - 0.52) / 0.22).clamp(0.0, 1.0);

        // Only reveal the filled bar once the user actually drags (zero block artifact at rest).
        final showFill = !_confirmed && clamped > 0.008;
        final fillWidth = (x + knob + pad).clamp(0.0, c.maxWidth);

        return GestureDetector(
          behavior: HitTestBehavior.opaque,
          dragStartBehavior: DragStartBehavior.down,
          onHorizontalDragStart: _interactive
              ? (_) {
                  _settle.stop();
                  setState(() => _dragging = true);
                }
              : null,
          onHorizontalDragUpdate: _interactive
              ? (d) {
                  final delta = (d.primaryDelta ?? 0) / maxTravel;
                  final next = (_progress + delta).clamp(0.0, 1.0);
                  final isArmed = next >= _confirmThreshold;
                  if (isArmed != _armed) {
                    _armed = isArmed;
                    HapticFeedback.selectionClick();
                  }
                  setState(() => _progress = next);
                }
              : null,
          onHorizontalDragEnd: _interactive
              ? (details) {
                  final vx = details.primaryVelocity ?? 0;
                  final flung = vx > 380 && _progress >= 0.40;
                  setState(() => _dragging = false);
                  if (ready || flung) {
                    _fire();
                  } else {
                    _armed = false;
                    _settleTo(0.0);
                  }
                }
              : null,
          onHorizontalDragCancel: _interactive ? _cancelDrag : null,
          child: Container(
            height: h,
            decoration: BoxDecoration(
              color: _confirmed
                  ? null
                  : (foodflow.isDark
                      ? foodflow.elevatedSurface
                      : _c1.withOpacity(0.08)),
              gradient: _confirmed ? _gradient : null,
              borderRadius: radius,
              border: Border.all(
                color: _confirmed ? Colors.transparent : _c1.withOpacity(0.28),
                width: 1.4,
              ),
              boxShadow: [
                BoxShadow(
                  color: _c1.withOpacity(_confirmed ? 0.30 : 0.12),
                  blurRadius: 14,
                  offset: const Offset(0, 5),
                ),
              ],
            ),
            child: ClipRRect(
              borderRadius: radius,
              child: Stack(
                alignment: Alignment.center,
                children: [
                  // Smooth rounded progress fill behind the knob while dragging
                  if (showFill)
                    Positioned(
                      left: 0,
                      top: 0,
                      bottom: 0,
                      width: fillWidth,
                      child: DecoratedBox(
                        decoration: BoxDecoration(
                          gradient: _gradient,
                          borderRadius: radius,
                        ),
                      ),
                    ),

                  // Resting label (fades out as knob slides right)
                  if (!_confirmed && restingFade > 0.01)
                    Padding(
                      padding: EdgeInsets.only(left: knob + 12, right: 16),
                      child: Opacity(
                        opacity: restingFade,
                        child: Text(
                          widget.loading ? 'Please wait…' : widget.label,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            color: foodflow.ink,
                            fontSize: 14.5,
                            fontWeight: FontWeight.w800,
                            letterSpacing: 0.1,
                          ),
                        ),
                      ),
                    ),

                  // Armed white label on top of the filled gradient track
                  if (!_confirmed && armedFade > 0.01)
                    Padding(
                      padding: EdgeInsets.only(left: 16, right: knob + 12),
                      child: Opacity(
                        opacity: armedFade,
                        child: Text(
                          ready ? 'Release to confirm' : widget.label,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 14.5,
                            fontWeight: FontWeight.w800,
                            letterSpacing: 0.1,
                          ),
                        ),
                      ),
                    ),

                  // Confirmed / submitting label
                  if (_confirmed)
                    Padding(
                      padding: EdgeInsets.only(left: 16, right: knob + 12),
                      child: Text(
                        widget.confirmedLabel,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 15,
                          fontWeight: FontWeight.w800,
                          letterSpacing: 0.2,
                        ),
                      ),
                    ),

                  // Subtle travelling shimmer at rest (GPU-isolated via RepaintBoundary)
                  if (_interactive && !_dragging && clamped < 0.02)
                    Positioned.fill(
                      child: IgnorePointer(
                        child: RepaintBoundary(
                          child: AnimatedBuilder(
                            animation: _shine,
                            builder: (context, _) {
                              return Align(
                                alignment:
                                    Alignment(-1.3 + 2.6 * _shine.value, 0),
                                child: Container(
                                  width: 64,
                                  height: h,
                                  decoration: BoxDecoration(
                                    gradient: LinearGradient(
                                      colors: [
                                        Colors.white.withOpacity(0),
                                        Colors.white.withOpacity(0.32),
                                        Colors.white.withOpacity(0),
                                      ],
                                    ),
                                  ),
                                ),
                              );
                            },
                          ),
                        ),
                      ),
                    ),

                  // Draggable knob (direct Positioned for zero jitter)
                  Positioned(
                    left: x,
                    top: pad,
                    child: Container(
                      width: knob,
                      height: knob,
                      decoration: BoxDecoration(
                        color: _confirmed ? Colors.white : null,
                        gradient: _confirmed ? null : _gradient,
                        shape: BoxShape.circle,
                        boxShadow: [
                          BoxShadow(
                            color: _c1.withOpacity(0.30),
                            blurRadius: 10,
                            offset: const Offset(0, 3),
                          ),
                        ],
                      ),
                      alignment: Alignment.center,
                      child: (widget.loading || _confirmed)
                          ? SizedBox(
                              width: 20,
                              height: 20,
                              child: CircularProgressIndicator(
                                strokeWidth: 2.3,
                                valueColor: AlwaysStoppedAnimation(
                                  _confirmed ? _c1 : Colors.white,
                                ),
                              ),
                            )
                          : Icon(
                              ready ? Icons.check_rounded : widget.icon,
                              color: Colors.white,
                              size: 24,
                            ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
