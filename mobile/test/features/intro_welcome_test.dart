@Timeout(Duration(minutes: 5))
library;

import 'dart:async';
import 'dart:convert';
import 'dart:ui' as ui;

import 'package:albahar_customer/app.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/core/router/app_router.dart';
import 'package:albahar_customer/core/theme/app_theme.dart';
import 'package:albahar_customer/core/widgets/language_switch.dart';
import 'package:albahar_customer/features/onboarding/presentation/art/intro_art_window.dart';
import 'package:albahar_customer/features/onboarding/presentation/intro_page.dart';
import 'package:albahar_customer/features/onboarding/presentation/intro_welcome_page.dart';
import 'package:albahar_customer/features/onboarding/presentation/onboarding_screens.dart';
import 'package:albahar_customer/features/onboarding/presentation/state/intro_welcome_state.dart';
import 'package:albahar_customer/features/public_config/domain/intro_welcome.dart';
import 'package:albahar_customer/features/public_config/domain/public_config.dart';
import 'package:albahar_customer/l10n/generated/app_localizations.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../helpers/fakes.dart';
import '../helpers/home_slider_fakes.dart' show BrokenPicture, FakePicture, NeverLoadingPicture, fakePictures;
import '../qa/test_fonts.dart';

AppLocalizations get en => lookupAppLocalizations(const Locale('en'));
AppLocalizations get ar => lookupAppLocalizations(const Locale('ar'));

typedef Pictures = ImageProvider Function(String url);

Map<String, dynamic> image(String url, {int width = 1200, int height = 1200}) => {
  'url': url,
  'width': width,
  'height': height,
};

/// `intro.welcome` as the server sends it.
Map<String, dynamic> welcome({
  String layout = 'image_text',
  Map<String, dynamic>? imageEn,
  Map<String, dynamic>? imageAr,
  String? te = 'Hala from us',
  String? ta = 'حيّاكم من البحار',
  String? be = 'Our own words.',
  String? ba = 'كلماتنا نحن.',
}) => {
  'layout': layout,
  'image': {
    'en': imageEn ?? image('https://cdn.test/page.webp'),
    'ar': imageAr ?? imageEn ?? image('https://cdn.test/page.webp'),
  },
  'title': {'en': te, 'ar': ta},
  'body': {'en': be, 'ar': ba},
};

Map<String, dynamic> config(Object? page) => {
  'designed_by': {'en': '', 'ar': ''},
  'intro': {'slides': <Object?>[], 'welcome': page},
  'returns_enabled': true,
};

FakeHandler serving(Object? page) => routes({'GET /app-config': (_) => ok(config(page))});

Future<void> settle(WidgetTester t, [int frames = 8]) async {
  for (var i = 0; i < frames; i++) {
    await t.pump(const Duration(milliseconds: 120));
  }
}

Future<void> teardown(WidgetTester t) async {
  await t.pumpWidget(const SizedBox.shrink());
  await t.pump(const Duration(seconds: 10));
}

/// A picture that arrives when the test says so.
class LatePicture extends ImageProvider<LatePicture> {
  LatePicture(this.arrival);
  final Completer<ui.Image> arrival;

  @override
  Future<LatePicture> obtainKey(ImageConfiguration configuration) => SynchronousFuture<LatePicture>(this);

  @override
  ImageStreamCompleter loadImage(LatePicture key, ImageDecoderCallback decode) =>
      OneFrameImageStreamCompleter(arrival.future.then((image) => ImageInfo(image: image.clone())));
}

void screen(WidgetTester t, Size size) {
  t.view.physicalSize = size;
  t.view.devicePixelRatio = 1;
  addTearDown(t.view.reset);
}

/// The intro on its own, without the splash.
Future<TestHarness> pumpIntro(
  WidgetTester t, {
  required Pictures pictures,
  FakeHandler? handler,
  String locale = 'en',
  Size size = const Size(390, 844),
  Map<String, Object> prefs = const {},
  bool dark = false,
  double text = 1,
}) async {
  screen(t, size);
  final h = await TestHarness.create(
    prefs: {'locale': locale, ...prefs},
    handler: handler ?? serving(welcome()),
    overrides: [introPictureProvider.overrideWithValue(pictures)],
  );
  await t.pumpWidget(
    UncontrolledProviderScope(
      container: h.container,
      child: Consumer(
        builder: (context, ref, _) {
          final l = Locale(ref.watch(localeCodeProvider));
          return MaterialApp(
            locale: l,
            supportedLocales: supportedLocales,
            localizationsDelegates: const [
              AppLocalizations.delegate,
              GlobalMaterialLocalizations.delegate,
              GlobalWidgetsLocalizations.delegate,
              GlobalCupertinoLocalizations.delegate,
            ],
            theme: AppTheme.light(l),
            darkTheme: AppTheme.dark(l),
            themeMode: dark ? ThemeMode.dark : ThemeMode.light,
            builder: (context, child) => MediaQuery(
              data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(text)),
              child: child!,
            ),
            home: const OnboardingScreen(),
          );
        },
      ),
    ),
  );
  await settle(t);
  return h;
}

/// The real app on a first launch, from the splash.
Future<TestHarness> boot(WidgetTester t, {required Pictures pictures, FakeHandler? handler}) async {
  screen(t, const Size(390, 844));
  final h = await TestHarness.create(
    prefs: const {'locale': 'en'},
    handler: handler ?? serving(welcome()),
    overrides: [introPictureProvider.overrideWithValue(pictures)],
  );
  await t.pumpWidget(
    UncontrolledProviderScope(container: h.container, child: const AlBaharApp(watchConnectivity: false)),
  );
  return h;
}

String path(TestHarness h) => h.read(routerProvider).routerDelegate.currentConfiguration.matches.last.matchedLocation;

Finder count(int page, int of) => find.bySemanticsLabel('$page / $of');

void main() {
  setUpAll(loadAppFonts);

  group('IntroWelcome', () {
    test('reads the page, and a language without its own picture uses the other one', () {
      final w = IntroWelcome.fromJson(welcome())!;
      expect((w.text.title('en'), w.text.body('ar')), ('Hala from us', 'كلماتنا نحن.'));
      expect(w.image('ar').url, 'https://cdn.test/page.webp');
      final one = IntroWelcome.fromJson({
        'layout': 'image_only',
        'image': {'ar': image('https://cdn.test/ar.webp', height: 1800)},
      })!;
      expect(one.image('en').url, 'https://cdn.test/ar.webp');
      expect(one.image('en').aspectRatio, closeTo(1200 / 1800, 0.0001));
    });

    test('"picture only" never carries words, even if a server sent some', () {
      expect(IntroWelcome.fromJson(welcome(layout: 'image_only'))!.text.title('en'), isNull);
    });

    test('anything incomplete or odd means no page, never an error', () {
      for (final raw in <Object?>[
        null,
        'x',
        5,
        <Object?>[],
        <String, Object?>{},
        {'layout': 'image_only'},
        {'layout': 'image_only', 'image': 'x'},
        welcome(imageEn: image('')),
        welcome(imageEn: image('/storage/x.webp')),
        welcome(imageEn: image('javascript:alert(1)')),
        welcome(imageEn: image('file:///etc/hosts')),
        welcome(imageEn: image('https://cdn.test/a.webp', width: 0)),
        welcome(imageEn: image('https://cdn.test/a.webp', width: 9000, height: 10)),
        {
          'image': {
            'en': {'url': 5, 'width': 10, 'height': 10},
          },
        },
      ]) {
        expect(IntroWelcome.fromJson(raw), isNull, reason: '$raw');
      }
    });

    test('is kept with the rest of the config and reads back the same', () {
      for (final page in [welcome(), welcome(layout: 'image_only')]) {
        final c = PublicConfig.fromJson(config(page));
        final back = PublicConfig.fromJson(jsonDecode(jsonEncode(c.toJson())) as Map<String, dynamic>);
        expect(back, c);
        expect(back.hashCode, c.hashCode);
        expect(c, isNot(PublicConfig.fromJson(config(null))));
      }
    });
  });

  group('the intro', () {
    testWidgets('starts with the owner\'s page, then has its own three slides', (t) async {
      final semantics = t.ensureSemantics();
      await pumpIntro(t, pictures: await fakePictures(t));
      expect(find.byType(IntroWelcomePage), findsOneWidget);
      expect(find.text('Hala from us'), findsOneWidget);
      expect(find.text('Our own words.'), findsOneWidget);
      expect(t.widget<IntroArtWindow>(find.byType(IntroArtWindow)).picture, isNotNull);
      expect(find.text(en.onboardingTitle1), findsNothing);
      expect(count(1, 4), findsOneWidget);

      for (final (i, title) in [en.onboardingTitle1, en.onboardingTitle2, en.onboardingTitle3].indexed) {
        expect(find.text(en.getStarted), findsNothing);
        await t.tap(find.text(en.next));
        await settle(t);
        expect(find.text(title), findsOneWidget);
        expect(count(i + 2, 4), findsOneWidget);
      }
      expect(find.text(en.getStarted), findsOneWidget);
      expect(t.takeException(), isNull);
      semantics.dispose();
      await teardown(t);
    });

    testWidgets('shows a picture on its own whole, whatever its shape, on every screen size', (t) async {
      final pictures = await fakePictures(t);
      for (final size in const [Size(320, 568), Size(390, 844), Size(844, 390), Size(1024, 1366)]) {
        for (final (w, h) in [(1080, 1700), (1600, 800), (1200, 1200)]) {
          final page = welcome(
            layout: 'image_only',
            imageEn: image('https://cdn.test/$w-$h.webp', width: w, height: h),
          );
          await pumpIntro(t, pictures: pictures, handler: serving(page), size: size);
          expect(find.byType(IntroPicturePage), findsOneWidget);
          expect(find.byType(IntroPage), findsNothing);
          expect(find.bySemanticsLabel(en.appFullName), findsOneWidget);
          final shown = t.getRect(find.descendant(of: find.byType(IntroPicturePage), matching: find.byType(ClipRRect)));
          expect(shown.width / shown.height, closeTo(w / h, 0.02), reason: '$size $w x $h');
          expect(shown.left, greaterThanOrEqualTo(0));
          expect(shown.right, lessThanOrEqualTo(size.width));
          expect(shown.bottom, lessThanOrEqualTo(t.getRect(find.byType(FilledButton)).top));
          expect(t.takeException(), isNull);
          await teardown(t);
        }
      }
    });

    testWidgets('a language without words shows the picture alone; the other keeps its words', (t) async {
      await pumpIntro(
        t,
        pictures: await fakePictures(t),
        handler: serving(welcome(te: null, be: null)),
      );
      expect(find.byType(IntroPicturePage), findsOneWidget);
      expect(find.text('حيّاكم من البحار'), findsNothing);
      await t.tap(find.byType(LanguageSwitch));
      await settle(t);
      expect(find.byType(IntroPicturePage), findsNothing);
      expect(find.text('حيّاكم من البحار'), findsOneWidget);
      expect(find.text('كلماتنا نحن.'), findsOneWidget);
      await teardown(t);
    });

    testWidgets('each language has its own picture, both fetched before they are needed', (t) async {
      final asked = <String>[];
      final page = welcome(
        layout: 'image_only',
        imageEn: image('https://cdn.test/en.webp'),
        imageAr: image('https://cdn.test/ar.webp'),
      );
      await pumpIntro(t, pictures: await fakePictures(t, asked: asked), handler: serving(page));
      expect(asked, containsAll(['https://cdn.test/en.webp', 'https://cdn.test/ar.webp']));
      String shown() => (t.widget<Image>(find.byType(Image)).image as FakePicture).url;
      expect(shown(), 'https://cdn.test/en.webp');
      await t.tap(find.byType(LanguageSwitch));
      await settle(t);
      expect(shown(), 'https://cdn.test/ar.webp');
      await teardown(t);
    });

    testWidgets('has its own three slides only when there is no page or its picture cannot be loaded', (t) async {
      for (final (handler, pictures) in <(FakeHandler, Pictures)>[
        (serving(null), await fakePictures(t)),
        (serving(welcome()), (_) => const BrokenPicture()),
        (serving(welcome()), (_) => const NeverLoadingPicture()),
        ((_) => error(503, 'down'), await fakePictures(t)),
      ]) {
        final semantics = t.ensureSemantics();
        await pumpIntro(t, pictures: pictures, handler: handler);
        expect(find.byType(IntroWelcomePage), findsNothing);
        expect(find.text(en.onboardingTitle1), findsOneWidget);
        expect(count(1, 3), findsOneWidget);
        expect(t.takeException(), isNull);
        semantics.dispose();
        await teardown(t);
      }
    });

    testWidgets('a missing Arabic picture falls back to the main one after a language switch', (t) async {
      final good = await fakePictures(t);
      final page = welcome(
        layout: 'image_only',
        imageEn: image('https://cdn.test/en.webp'),
        imageAr: image('https://cdn.test/gone.webp'),
      );
      await pumpIntro(
        t,
        pictures: (url) => url.endsWith('gone.webp') ? const BrokenPicture() : good(url),
        handler: serving(page),
      );
      await t.tap(find.byType(LanguageSwitch));
      await settle(t);
      expect(
        t.widgetList<Image>(find.byType(Image)).map((i) => i.image).whereType<FakePicture>().map((p) => p.url),
        ['https://cdn.test/en.webp'],
      );
      expect(t.takeException(), isNull);
      await teardown(t);
    });

    testWidgets('works offline from the last answer kept on the phone', (t) async {
      final h = await pumpIntro(
        t,
        pictures: await fakePictures(t),
        handler: (_) => error(503, 'down'),
        prefs: {'public_config': jsonEncode(PublicConfig.fromJson(config(welcome())).toJson())},
      );
      expect(find.text('Hala from us'), findsOneWidget);
      expect(h.read(introWelcomeProvider), isNotNull);
      await teardown(t);
    });

    testWidgets('a page that arrives late takes the first place only while the customer has not moved', (t) async {
      final ready = (await fakePictures(t))('x') as FakePicture;
      for (final moved in [false, true]) {
        final arrival = Completer<ui.Image>();
        final late = LatePicture(arrival);
        await pumpIntro(t, pictures: (_) => late);
        expect(find.text(en.onboardingTitle1), findsOneWidget);
        if (moved) {
          await t.fling(find.byType(PageView), const Offset(-300, 0), 1200);
          await settle(t);
          expect(find.text(en.onboardingTitle2), findsOneWidget);
        }
        arrival.complete(ready.image);
        await settle(t);
        expect(find.byType(IntroWelcomePage), moved ? findsNothing : findsOneWidget);
        expect(find.text(en.onboardingTitle2), moved ? findsOneWidget : findsNothing);
        expect(t.takeException(), isNull);
        await teardown(t);
      }
    });

    testWidgets('fits small screens, wide screens and large text in both languages, light and dark', (t) async {
      final pictures = await fakePictures(t);
      final long = welcome(te: 'W' * 40, ta: 'ب' * 40, be: 'word ' * 24, ba: 'كلمة ' * 24);
      for (final size in const [Size(320, 568), Size(390, 844), Size(1024, 768)]) {
        for (final locale in ['en', 'ar']) {
          for (final text in [1.0, 2.0]) {
            await pumpIntro(
              t,
              pictures: pictures,
              handler: serving(long),
              locale: locale,
              size: size,
              text: text,
              dark: locale == 'ar',
            );
            expect(find.byType(IntroWelcomePage), findsOneWidget);
            expect(t.takeException(), isNull, reason: '$size $locale $text');
            await teardown(t);
          }
        }
      }
    });
  });

  group('the splash', () {
    testWidgets('opens on the owner\'s page at the usual time when it is ready', (t) async {
      final h = await boot(t, pictures: await fakePictures(t));
      await t.pump(const Duration(milliseconds: 1400));
      expect(path(h), '/splash');
      await t.pump(const Duration(milliseconds: 200));
      await settle(t);
      expect(path(h), '/onboarding');
      expect(find.text('Hala from us'), findsOneWidget);
      await teardown(t);
    });

    testWidgets('waits a little for a slow picture, and never longer than that', (t) async {
      final ready = (await fakePictures(t))('x') as FakePicture;
      final arrival = Completer<ui.Image>();
      final late = LatePicture(arrival);
      var h = await boot(t, pictures: (_) => late);
      await t.pump(const Duration(milliseconds: 1600));
      await t.pump(const Duration(milliseconds: 800));
      expect(path(h), '/splash');
      arrival.complete(ready.image);
      await settle(t);
      expect(path(h), '/onboarding');
      expect(find.text('Hala from us'), findsOneWidget);
      await teardown(t);

      h = await boot(t, pictures: (_) => const NeverLoadingPicture());
      await t.pump(const Duration(milliseconds: 1600));
      await t.pump(SplashScreen.welcomeGrace);
      await settle(t);
      expect(path(h), '/onboarding');
      expect(find.text(en.onboardingTitle1), findsOneWidget);
      await teardown(t);
    });

    testWidgets('does not wait when there is no page, or no connection', (t) async {
      for (final handler in <FakeHandler>[serving(null), (_) => error(503, 'down')]) {
        final h = await boot(t, pictures: await fakePictures(t), handler: handler);
        await t.pump(const Duration(milliseconds: 1600));
        await t.pump(const Duration(milliseconds: 50));
        await t.pump(const Duration(milliseconds: 50));
        expect(path(h), '/onboarding');
        await teardown(t);
      }
    });
  });
}
