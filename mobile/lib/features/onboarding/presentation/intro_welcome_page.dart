import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/features/onboarding/presentation/intro_page.dart';
import 'package:albahar_customer/features/onboarding/presentation/state/intro_welcome_state.dart';
import 'package:albahar_customer/features/public_config/domain/intro_welcome.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// The owner's own first page of the intro: the picture in the arched window with the words under it, like the other slides;
/// or, when the current language has no words, the picture alone.
class IntroWelcomePage extends StatelessWidget {
  const IntroWelcomePage({super.key, required this.welcome, required this.index, required this.controller});

  final IntroWelcome welcome;
  final int index;
  final PageController controller;

  @override
  Widget build(BuildContext context) {
    final code = Localizations.localeOf(context).languageCode;
    final image = welcome.image(code);
    final title = welcome.text.title(code) ?? '';
    final body = welcome.text.body(code) ?? '';
    final spare = welcome.image(code == 'ar' ? 'en' : 'ar');
    final label = context.l10n.appFullName;
    if (title.isEmpty && body.isEmpty) {
      return IntroPicturePage(
        picture: _Picture(image: image, spare: spare, fit: BoxFit.contain),
        aspectRatio: image.aspectRatio,
        label: label,
        index: index,
        controller: controller,
      );
    }
    return IntroPage(
      slide: IntroSlide(
        title: title,
        body: body,
        artLabel: label,
        picture: _Picture(image: image, spare: spare, fit: BoxFit.cover),
      ),
      index: index,
      controller: controller,
    );
  }
}

/// The picture, which is loaded before the page is shown. Only after a language switch it can still be on its way (a calm
/// surface shows meanwhile) or missing (the other language's picture takes its place).
class _Picture extends ConsumerWidget {
  const _Picture({required this.image, required this.spare, required this.fit});

  final IntroPictureRef image;
  final IntroPictureRef spare;
  final BoxFit fit;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final provide = ref.watch(introPictureProvider);
    final surface = ColoredBox(color: context.palette.surfaceMuted, child: const SizedBox.expand());
    Widget picture(IntroPictureRef from, {required Widget otherwise}) => Image(
      image: provide(from.url),
      fit: fit,
      width: double.infinity,
      height: double.infinity,
      excludeFromSemantics: true,
      frameBuilder: (_, child, frame, sync) => sync || frame != null ? child : surface,
      errorBuilder: (_, _, _) => otherwise,
    );
    return picture(image, otherwise: spare == image ? surface : picture(spare, otherwise: surface));
  }
}
