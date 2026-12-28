import 'dart:async';

import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/features/public_config/domain/intro_welcome.dart';
import 'package:albahar_customer/features/public_config/presentation/state/public_config_state.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Gives the picture for an address. The app uses the disk-cached network image; a test brings its own pictures.
final introPictureProvider = Provider<ImageProvider Function(String url)>((ref) => CachedNetworkImageProvider.new);

/// The owner's welcome page once it can be shown at once: its picture for the current language is loaded. Null while there is no
/// such page, while the picture is on its way, and when it cannot be loaded (offline, deleted): the intro then has its own
/// slides only, so a customer never sees an empty frame or an error.
class IntroWelcomeController extends Notifier<IntroWelcome?> {
  final _settled = Completer<void>();
  final _held = <(ImageStream, ImageStreamListener)>[];

  /// What was asked for last, and the work on it. A newer request makes the older one's result count for nothing.
  IntroWelcome? _asked;
  Future<void> _work = Future.value();

  @override
  IntroWelcome? build() {
    ref.onDispose(_release);
    ref.listen(publicConfigProvider.select((c) => c.introWelcome), (_, next) => _want(next));
    unawaited(_start());
    return null;
  }

  /// Completes when it is known whether the page can be shown: the server has answered (or failed) and the picture is loaded
  /// (or failed). It can take as long as the network does, so whoever waits for it sets its own limit.
  Future<void> get settled => _settled.future;

  Future<void> _start() async {
    final config = ref.read(publicConfigProvider.notifier);
    _want(ref.read(publicConfigProvider).introWelcome);
    await config.firstAnswer;
    if (!ref.mounted) return;
    _want(ref.read(publicConfigProvider).introWelcome);
    await _work;
    if (!_settled.isCompleted) _settled.complete();
  }

  void _want(IntroWelcome? next) {
    if (next == _asked) return;
    _asked = next;
    _work = _load(next);
  }

  Future<void> _load(IntroWelcome? next) async {
    var loaded = false;
    if (next == null) {
      await null; // the state never changes while something is being built
    } else {
      final code = ref.read(localeCodeProvider);
      final here = next.image(code).url;
      final other = next.image(code == 'ar' ? 'en' : 'ar').url;
      if (other != here) unawaited(_picture(other)); // ready for the language switch
      loaded = await _picture(here);
    }
    if (ref.mounted && next == _asked) state = loaded ? next : null;
  }

  /// Loads one picture and keeps it in memory for as long as the intro needs it. False when it cannot be loaded.
  Future<bool> _picture(String url) {
    final done = Completer<bool>();
    final stream = ref.read(introPictureProvider)(url).resolve(ImageConfiguration.empty);
    final listener = ImageStreamListener(
      (image, _) {
        image.dispose();
        if (!done.isCompleted) done.complete(true);
      },
      onError: (_, _) {
        if (!done.isCompleted) done.complete(false);
      },
    );
    _held.add((stream, listener));
    stream.addListener(listener);
    return done.future;
  }

  void _release() {
    for (final (stream, listener) in _held) {
      stream.removeListener(listener);
    }
    _held.clear();
  }
}

/// Kept only while the splash or the intro is showing: after that nothing needs the picture in memory.
final introWelcomeProvider = NotifierProvider.autoDispose<IntroWelcomeController, IntroWelcome?>(
  IntroWelcomeController.new,
);
