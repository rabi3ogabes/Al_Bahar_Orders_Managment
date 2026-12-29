import 'package:albahar_customer/core/utils/json.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:flutter/foundation.dart';

/// Qatar's blue building plate (docs/api/BLUE_PLATE.md): zone 1–99, street 1–999, building 1–9999, the same rules as the
/// server and the web store. Arabic digits are read as 0-9 and leading zeros are dropped ("٠٤٥" is zone 45).
abstract final class BluePlateRules {
  static const zoneMax = 99;
  static const streetMax = 999;
  static const buildingMax = 9999;

  /// The number as the server saves it: Western digits, no spaces, no leading zeros; '' when empty.
  static String clean(String input) {
    final digits = AsciiDigitsFormatter.convert(input).replaceAll(RegExp(r'\s'), '');
    if (digits.isEmpty) return '';
    if (!RegExp(r'^\d+$').hasMatch(digits)) return digits;
    final trimmed = digits.replaceFirst(RegExp(r'^0+'), '');
    return trimmed.isEmpty ? '0' : trimmed;
  }

  /// Is [input] outside 1..[max]? An empty box is not an error by itself (the plate is optional when the map pin is set).
  static bool outOfRange(String input, int max) {
    final v = clean(input);
    if (v.isEmpty) return false;
    final n = int.tryParse(v);
    return n == null || n < 1 || n > max;
  }
}

/// The plate of an address as the server sends it (`blue_plate`): null when the address has none.
@immutable
class BluePlate {
  const BluePlate({this.zone, this.street, this.building, this.unit, this.text = ''});

  static BluePlate? maybe(Object? json) {
    if (json is! Map) return null;
    final m = asMap(json);
    final p = BluePlate(
      zone: asStringOrNull(m['zone']),
      street: asStringOrNull(m['street']),
      building: asStringOrNull(m['building']),
      unit: asStringOrNull(m['unit']),
      text: asString(m['text']),
    );
    return p.isEmpty ? null : p;
  }

  /// From the loose fields of an address or an order's snapshot, for an older server without `blue_plate`.
  static BluePlate? fromAddress(Map<String, dynamic>? address) {
    if (address == null) return null;
    return maybe(address['blue_plate']) ??
        (() {
          String? n(Object? v) {
            final s = v == null ? '' : BluePlateRules.clean(v.toString());
            return s.isEmpty ? null : s;
          }

          final p = BluePlate(
            zone: n(address['zone_number']),
            street: n(address['street_number']),
            building: n(address['building_number']),
            unit: (address['unit_number']?.toString().trim().isEmpty ?? true)
                ? null
                : address['unit_number'].toString().trim(),
          );
          return p.isEmpty ? null : p;
        })();
  }

  final String? zone;
  final String? street;
  final String? building;
  final String? unit;

  /// The server's own line, in the language of the request (may be empty from an older server).
  final String text;

  bool get isEmpty => zone == null && street == null && building == null;

  /// "Zone 45 · Street 820 · Building 12 · Unit 3" in the reader's words.
  String line({required String zone, required String street, required String building, required String unit}) => [
    if (this.zone != null) '$zone ${this.zone}',
    if (this.street != null) '$street ${this.street}',
    if (this.building != null) '$building ${this.building}',
    if (this.unit != null) '$unit ${this.unit}',
  ].join(' · ');

  @override
  bool operator ==(Object other) =>
      other is BluePlate &&
      other.zone == zone &&
      other.street == street &&
      other.building == building &&
      other.unit == unit;

  @override
  int get hashCode => Object.hash(zone, street, building, unit);
}
