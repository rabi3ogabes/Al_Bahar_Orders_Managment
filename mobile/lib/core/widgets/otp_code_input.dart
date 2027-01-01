import 'dart:async';
import 'dart:math' as math;

import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// A one-time code shown as [length] boxes (6 by default), used for the WhatsApp / SMS sign-in code and the reset codes.
///
/// One real text field lies, invisible, over the boxes, so everything a phone offers for codes keeps working:
/// - the code suggested above the keyboard (iOS "From Messages", Gboard), through [AutofillHints.oneTimeCode];
/// - pasting a code or a whole message ("Your Al Bahar code is 123456"): the code in it is taken;
/// - Arabic-Indic digits from an Arabic keyboard, turned into 0-9;
/// - backspace, which simply removes the last digit.
/// The [pasteLabel] button pastes a copied code with one tap (WhatsApp's "Copy code" button). On Android, a code copied while the
/// person was away (in WhatsApp) is filled in when they come back, unless it was already on the clipboard when this screen opened.
/// The boxes always run left to right, also in Arabic. [onCompleted] is called once all the digits are in.
class OtpCodeInput extends StatefulWidget {
  const OtpCodeInput({
    super.key,
    required this.controller,
    required this.label,
    this.length = 6,
    this.onCompleted,
    this.onChanged,
    this.errorText,
    this.enabled = true,
    this.autofocus = true,
    this.pasteLabel,
    this.pasteEmptyText,
    this.fillFromClipboardOnReturn = true,
    this.showLabel = false,
  });

  final TextEditingController controller;

  /// What the field is, for screen readers ("Verification code").
  final String label;
  final int length;
  final ValueChanged<String>? onCompleted;
  final ValueChanged<String>? onChanged;
  final String? errorText;
  final bool enabled;
  final bool autofocus;

  /// The "Paste code" button; without it no button is shown.
  final String? pasteLabel;

  /// Shown under the boxes when the clipboard holds no code.
  final String? pasteEmptyText;

  /// Android only: fill in a code copied in another app (WhatsApp) when the person comes back.
  final bool fillFromClipboardOnReturn;

  /// Shows [label] above the boxes (for a form with other fields; a code screen's title already says it).
  final bool showLabel;

  /// Back from another app (WhatsApp, where the code was copied) the code is filled in. Android lets an app read the clipboard only once its
  /// window has the focus again, so the read waits this long after coming back. A code filled in (or tried) once is never filled in again.
  static const returnReadDelay = Duration(milliseconds: 350);

  /// Tests only: forgets the codes completed so far.
  @visibleForTesting
  static void forgetCompletedCodes() => _OtpCodeInputState._spent.clear();

  /// The code of [length] digits in [text] (a pasted message, say), standing on its own, or null. A code written in groups ("123 456",
  /// "123-456") counts too, when exactly [length] digits stand together (a phone number or a date never does).
  static String? codeIn(String text, {int length = 6}) {
    final s = AsciiDigitsFormatter.convert(text);
    final plain = RegExp('(?<![0-9])[0-9]{$length}(?![0-9])').firstMatch(s)?.group(0);
    if (plain != null) return plain;
    const gap = '[ \\-\u00a0]';
    final grouped = RegExp('(?<![0-9]$gap?)[0-9](?:$gap?[0-9]){${length - 1}}(?!$gap?[0-9])').firstMatch(s)?.group(0);
    return grouped?.replaceAll(RegExp('[^0-9]'), '');
  }

  @override
  State<OtpCodeInput> createState() => _OtpCodeInputState();
}

class _OtpCodeInputState extends State<OtpCodeInput> with WidgetsBindingObserver, TickerProviderStateMixin {
  final _focus = FocusNode();
  late final AnimationController _caret = AnimationController(vsync: this, duration: const Duration(milliseconds: 520));
  late final AnimationController _shake = AnimationController(vsync: this, duration: const Duration(milliseconds: 380));
  String? _lastFromClipboard;

  /// Every code completed on a code screen since the app started (sign-in, then "Forgot password"): one left on the clipboard is old and is
  /// never filled in by itself. Android clears the clipboard after an hour, which covers a code from an earlier run.
  static final Set<String> _spent = {};
  bool _leftTheApp = false;
  bool _pasteEmpty = false;

  bool get _watchClipboard =>
      widget.fillFromClipboardOnReturn && !kIsWeb && defaultTargetPlatform == TargetPlatform.android;

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_onText);
    _focus.addListener(_onFocus);
    // The clipboard is never read when the screen opens: Android (12 and later) would tell the person the app pasted from it.
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didUpdateWidget(OtpCodeInput old) {
    super.didUpdateWidget(old);
    if (old.controller != widget.controller) {
      old.controller.removeListener(_onText);
      widget.controller.addListener(_onText);
    }
    if (widget.errorText != null && widget.errorText != old.errorText && !MediaQuery.disableAnimationsOf(context)) {
      unawaited(_shake.forward(from: 0));
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    widget.controller.removeListener(_onText);
    _focus.dispose();
    _caret.dispose();
    _shake.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused || state == AppLifecycleState.hidden) _leftTheApp = true;
    if (state == AppLifecycleState.resumed && _leftTheApp && _watchClipboard) unawaited(_fillFromClipboard());
  }

  Future<void> _fillFromClipboard() async {
    _leftTheApp = false;
    await Future<void>.delayed(OtpCodeInput.returnReadDelay);
    if (!mounted || !widget.enabled || widget.controller.text.length == widget.length) return;
    if (!(await Clipboard.hasStrings())) return;
    final data = await Clipboard.getData(Clipboard.kTextPlain);
    final code = OtpCodeInput.codeIn(data?.text ?? '', length: widget.length);
    if (!mounted ||
        code == null ||
        code == _lastFromClipboard ||
        _spent.contains(code) ||
        widget.controller.text.length == widget.length) {
      return;
    }
    _lastFromClipboard = code;
    _set(code);
  }

  Future<void> _paste() async {
    final data = await Clipboard.getData(Clipboard.kTextPlain);
    final code = OtpCodeInput.codeIn(data?.text ?? '', length: widget.length);
    if (!mounted) return;
    if (code == null) {
      setState(() => _pasteEmpty = true);
      return;
    }
    _lastFromClipboard = code;
    _set(code);
  }

  void _set(String code) {
    widget.controller.value = TextEditingValue(
      text: code,
      selection: TextSelection.collapsed(offset: code.length),
    );
    widget.onChanged?.call(code);
    if (code.length == widget.length) widget.onCompleted?.call(code);
  }

  void _onText() {
    final c = widget.controller;
    // The caret stays after the last digit: a tap on a box never splits the code.
    if (!c.selection.isCollapsed || c.selection.baseOffset != c.text.length) {
      c.selection = TextSelection.collapsed(offset: c.text.length);
    }
    if (_pasteEmpty) _pasteEmpty = false;
    if (c.text.length == widget.length) _spent.add(c.text);
    if (mounted) setState(() {});
  }

  void _onFocus() {
    if (_focus.hasFocus && !MediaQuery.disableAnimationsOf(context)) {
      unawaited(_caret.repeat(reverse: true));
    } else {
      _caret.stop();
    }
    setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final p = context.palette;
    final code = widget.controller.text;
    final error = widget.errorText;
    final note = error ?? (_pasteEmpty ? widget.pasteEmptyText : null);
    final digitStyle = context.text.headlineSmall?.copyWith(
      fontWeight: FontWeight.w700,
      color: p.ink,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    final boxes = LayoutBuilder(
      builder: (context, box) {
        const gap = AppSpace.xs;
        final w = ((box.maxWidth - gap * (widget.length - 1)) / widget.length).clamp(36.0, 56.0);
        final h = (w * 1.18).clamp(48.0, 64.0);
        return SizedBox(
          height: h,
          child: Stack(
            children: [
              ExcludeSemantics(
                child: Directionality(
                  textDirection: TextDirection.ltr,
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      for (var i = 0; i < widget.length; i++) ...[
                        if (i > 0) const SizedBox(width: gap),
                        _box(context, i, code, w, h, digitStyle),
                      ],
                    ],
                  ),
                ),
              ),
              Positioned.fill(child: _field(context)),
            ],
          ),
        );
      },
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (widget.showLabel)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpace.xs),
            child: ExcludeSemantics(
              child: Text(widget.label, style: context.text.labelLarge?.copyWith(color: p.muted)),
            ),
          ),
        AnimatedBuilder(
          animation: _shake,
          builder: (context, child) {
            final t = _shake.value;
            final dx = t == 0 ? 0.0 : math.sin(t * math.pi * 5) * 9 * (1 - t);
            return Transform.translate(offset: Offset(dx, 0), child: child);
          },
          child: boxes,
        ),
        AnimatedSize(
          duration: AppDurations.fast,
          child: note == null
              ? const SizedBox(width: double.infinity)
              : Padding(
                  padding: const EdgeInsets.only(top: AppSpace.xs),
                  child: Semantics(
                    liveRegion: true,
                    child: Text(
                      note,
                      key: const ValueKey('otp-input-note'),
                      textAlign: TextAlign.center,
                      style: context.text.bodySmall?.copyWith(color: error != null ? p.danger : p.muted),
                    ),
                  ),
                ),
        ),
        if (widget.pasteLabel != null && widget.enabled && code.length < widget.length)
          Center(
            child: TextButton.icon(
              key: const ValueKey('otp-paste'),
              onPressed: () => unawaited(_paste()),
              icon: const Icon(Icons.content_paste_rounded, size: 18),
              label: Text(widget.pasteLabel!),
            ),
          ),
      ],
    );
  }

  Widget _field(BuildContext context) {
    // Invisible but real: it takes the keyboard, the suggested code, a paste (long press) and the screen reader.
    return TextSelectionTheme(
      data: const TextSelectionThemeData(
        cursorColor: Colors.transparent,
        selectionColor: Colors.transparent,
        selectionHandleColor: Colors.transparent,
      ),
      child: Semantics(
        label: widget.label,
        child: TextField(
          key: const ValueKey('otp-input-field'),
          controller: widget.controller,
          focusNode: _focus,
          enabled: widget.enabled,
          autofocus: widget.autofocus,
          showCursor: false,
          autocorrect: false,
          enableSuggestions: false,
          keyboardType: TextInputType.number,
          textInputAction: TextInputAction.done,
          autofillHints: const [AutofillHints.oneTimeCode],
          textDirection: TextDirection.ltr,
          style: const TextStyle(color: Colors.transparent, fontSize: 1, height: 1),
          decoration: const InputDecoration(
            border: InputBorder.none,
            enabledBorder: InputBorder.none,
            focusedBorder: InputBorder.none,
            disabledBorder: InputBorder.none,
            errorBorder: InputBorder.none,
            focusedErrorBorder: InputBorder.none,
            filled: false,
            isCollapsed: true,
            counterText: '',
          ),
          inputFormatters: [_CodeFormatter(widget.length)],
          onTap: () => widget.controller.selection = TextSelection.collapsed(offset: widget.controller.text.length),
          onChanged: (v) {
            widget.onChanged?.call(v);
            if (v.length == widget.length) {
              Haptics.light();
              widget.onCompleted?.call(v);
            }
          },
          onSubmitted: (v) {
            if (v.length == widget.length) widget.onCompleted?.call(v);
          },
        ),
      ),
    );
  }

  Widget _box(BuildContext context, int i, String code, double w, double h, TextStyle? digitStyle) {
    final p = context.palette;
    final primary = context.colors.primary;
    final focused = _focus.hasFocus && widget.enabled;
    final filled = i < code.length;
    final active = focused && (i == code.length || (code.length == widget.length && i == widget.length - 1));
    final hasError = widget.errorText != null;
    final border = hasError
        ? p.danger
        : active
        ? primary
        : filled
        ? primary.withValues(alpha: 0.35)
        : p.line;
    return AnimatedContainer(
      duration: AppDurations.fast,
      curve: Curves.easeOutCubic,
      width: w,
      height: h,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: !widget.enabled
            ? p.surfaceMuted
            : (filled ? p.primarySoft.withValues(alpha: 0.45) : context.colors.surface),
        borderRadius: AppRadius.inputAll,
        border: Border.all(color: border, width: active || hasError ? 1.6 : 1),
        boxShadow: active
            ? [BoxShadow(color: primary.withValues(alpha: 0.12), blurRadius: 12, offset: const Offset(0, 4))]
            : null,
      ),
      child: AnimatedSwitcher(
        duration: AppDurations.fast,
        transitionBuilder: (child, a) => ScaleTransition(
          scale: Tween(begin: 0.6, end: 1.0).animate(a),
          child: FadeTransition(opacity: a, child: child),
        ),
        child: filled
            ? Text(code[i], key: ValueKey('d$i${code[i]}'), style: digitStyle)
            : active
            ? FadeTransition(
                key: const ValueKey('caret'),
                opacity: Tween(begin: 1.0, end: 0.15).animate(_caret),
                child: Container(width: 2, height: h * 0.42, color: primary),
              )
            : const SizedBox.shrink(),
      ),
    );
  }
}

/// Digits only (Arabic-Indic ones turned into 0-9), at most [length]. A paste longer than that, such as a whole message or a code
/// put over a half-typed one, gives the code it holds.
class _CodeFormatter extends TextInputFormatter {
  const _CodeFormatter(this.length);

  final int length;

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final raw = AsciiDigitsFormatter.convert(newValue.text);
    var digits = raw.replaceAll(RegExp('[^0-9]'), '');
    if (digits.length > length) {
      final inserted = newValue.text.startsWith(oldValue.text)
          ? newValue.text.substring(oldValue.text.length)
          : newValue.text;
      digits =
          OtpCodeInput.codeIn(inserted, length: length) ??
          OtpCodeInput.codeIn(raw, length: length) ??
          digits.substring(0, length);
    }
    return TextEditingValue(
      text: digits,
      selection: TextSelection.collapsed(offset: digits.length),
    );
  }
}
