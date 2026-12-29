import 'package:flutter/widgets.dart';

/// Calls [onShown] when its screen comes back into view: the page that covered it was closed, or its tab was chosen again (a hidden
/// page has its tickers switched off, see [TickerMode]), or the app came back to the foreground while the screen was in view. Not when
/// the screen is first built (a new screen reads its data anyway), and not while it stays hidden.
class ShownAgain extends StatefulWidget {
  const ShownAgain({super.key, required this.onShown, required this.child});

  final VoidCallback onShown;
  final Widget child;

  @override
  State<ShownAgain> createState() => _ShownAgainState();
}

class _ShownAgainState extends State<ShownAgain> with WidgetsBindingObserver {
  bool? _inView;
  bool _away = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final inView = TickerMode.valuesOf(context).enabled;
    if (_inView == false && inView) widget.onShown();
    _inView = inView;
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    switch (state) {
      case AppLifecycleState.hidden:
      case AppLifecycleState.paused:
        _away = true;
      case AppLifecycleState.resumed:
        if (_away && (_inView ?? true)) widget.onShown();
        _away = false;
      case AppLifecycleState.inactive:
      case AppLifecycleState.detached:
        break;
    }
  }

  @override
  Widget build(BuildContext context) => widget.child;
}
