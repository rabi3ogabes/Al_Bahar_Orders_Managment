import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/features/public_config/domain/intro_slide_text.dart';
import 'package:flutter/foundation.dart';

/// A picture of the welcome page: where it is and its size in pixels, so its place is known before it arrives.
@immutable
class IntroPictureRef {
  const IntroPictureRef({required this.url, required this.width, required this.height});

  /// Null for anything that cannot be shown: no web address, or no sensible size.
  static IntroPictureRef? fromJson(Object? json) {
    final map = asMapOrNull(json);
    if (map == null) return null;
    final url = map['url'];
    final width = asInt(map['width']);
    final height = asInt(map['height']);
    final uri = url is String ? Uri.tryParse(url) : null;
    if (uri == null || uri.host.isEmpty || (uri.scheme != 'https' && uri.scheme != 'http')) return null;
    if (width <= 0 || height <= 0 || width > height * 10 || height > width * 10) return null;
    return IntroPictureRef(url: url as String, width: width, height: height);
  }

  final String url;
  final int width;
  final int height;

  double get aspectRatio => width / height;

  JsonMap toJson() => {'url': url, 'width': width, 'height': height};

  @override
  bool operator ==(Object other) =>
      other is IntroPictureRef && other.url == url && other.width == width && other.height == height;

  @override
  int get hashCode => Object.hash(url, width, height);
}

/// The owner's own page in front of the intro slides (dashboard → Organization → "App first page"): a picture with a title and
/// text, or a picture alone. There is none (null in the config) until the owner makes one.
@immutable
class IntroWelcome {
  const IntroWelcome({required this.imageEn, required this.imageAr, this.text = IntroSlideText.none});

  /// Reads `intro.welcome`. Anything incomplete is null: the intro then starts on its own slides, as it always did.
  static IntroWelcome? fromJson(Object? json) {
    final map = asMapOrNull(json);
    if (map == null) return null;
    final image = asMap(map['image']);
    final en = IntroPictureRef.fromJson(image['en']);
    final ar = IntroPictureRef.fromJson(image['ar']);
    final any = en ?? ar;
    if (any == null) return null;
    return IntroWelcome(
      imageEn: en ?? any,
      imageAr: ar ?? any,
      text: map['layout'] == 'image_only' ? IntroSlideText.none : IntroSlideText.fromJson(map),
    );
  }

  final IntroPictureRef imageEn;
  final IntroPictureRef imageAr;

  /// The words; a language without any shows the picture alone (never the other language's words).
  final IntroSlideText text;

  IntroPictureRef image(String localeCode) => localeCode == 'ar' ? imageAr : imageEn;

  JsonMap toJson() => {
    'image': {'en': imageEn.toJson(), 'ar': imageAr.toJson()},
    ...text.toJson(),
  };

  @override
  bool operator ==(Object other) =>
      other is IntroWelcome && other.imageEn == imageEn && other.imageAr == imageAr && other.text == text;

  @override
  int get hashCode => Object.hash(imageEn, imageAr, text);
}
