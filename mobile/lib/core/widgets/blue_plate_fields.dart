import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/blue_plate.dart';
import 'package:albahar_customer/core/utils/validators.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// The colour of Qatar's building plates.
const bluePlateColor = Color(0xFF1F4E9C);

/// "Blue plate": three small number boxes drawn like the plate on the wall (zone, street, building), so the customer copies
/// what they see. Arabic digits become 0-9 as they are typed. One [FormField] checks the three together: each in range, and
/// all three once one is typed. The plate itself is optional (the map pin also finds the door).
class BluePlateFields extends StatelessWidget {
  const BluePlateFields({
    super.key,
    required this.zone,
    required this.street,
    required this.building,
    this.serverErrors = const {},
    this.onChanged,
  });

  final TextEditingController zone;
  final TextEditingController street;
  final TextEditingController building;

  /// The server's messages for `zone_number`, `street_number` and `building_number` (already in the customer's language).
  final Map<String, String?> serverErrors;
  final VoidCallback? onChanged;

  /// The first problem with the three numbers, or null when they are fine (all empty is fine).
  static String? problem(
    AppLocalizations l10n, {
    required String zone,
    required String street,
    required String building,
  }) {
    final fields = [
      (zone, BluePlateRules.zoneMax, l10n.zoneNumber),
      (street, BluePlateRules.streetMax, l10n.streetNumber),
      (building, BluePlateRules.buildingMax, l10n.buildingNumber),
    ];
    for (final (v, max, name) in fields) {
      if (BluePlateRules.outOfRange(v, max)) return l10n.bluePlateRange(name, max);
    }
    final typed = fields.where((f) => f.$1.trim().isNotEmpty).length;
    if (typed > 0 && typed < 3) return l10n.bluePlateIncomplete;
    return null;
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final server = [
      serverErrors['zone_number'],
      serverErrors['street_number'],
      serverErrors['building_number'],
    ].whereType<String>().toSet();
    return FormField<void>(
      validator: (_) => problem(l10n, zone: zone.text, street: street.text, building: building.text),
      builder: (field) {
        final messages = [?field.errorText, ...server];
        Widget box(String key, TextEditingController c, String label, int max, TextInputAction action) => Expanded(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(6, 8, 6, 10),
            child: Column(
              children: [
                Text(
                  label.toUpperCase(),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: context.text.labelSmall?.copyWith(
                    color: Colors.white70,
                    letterSpacing: 1.2,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 4),
                // One spoken name for the box ("Zone, 1–99"), merged into the text field's own node; the dash is only drawn.
                MergeSemantics(
                  child: Semantics(
                    label: '$label, 1–$max',
                    child: TextField(
                      key: ValueKey('blue-plate-$key'),
                      controller: c,
                      keyboardType: TextInputType.number,
                      textInputAction: action,
                      textAlign: TextAlign.center,
                      inputFormatters: [
                        const AsciiDigitsFormatter(),
                        FilteringTextInputFormatter.digitsOnly,
                        LengthLimitingTextInputFormatter('$max'.length + 2),
                      ],
                      onChanged: (_) {
                        field.didChange(null);
                        onChanged?.call();
                      },
                      cursorColor: Colors.white,
                      style: context.text.headlineSmall?.copyWith(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                      decoration: InputDecoration(
                        isDense: true,
                        hint: ExcludeSemantics(
                          child: Text('—', style: context.text.headlineSmall?.copyWith(color: Colors.white38)),
                        ),
                        filled: true,
                        fillColor: Colors.white.withValues(alpha: 0.12),
                        // At least 48dp high: a comfortable tap target for a thumb.
                        constraints: const BoxConstraints(minHeight: 48),
                        contentPadding: const EdgeInsets.symmetric(vertical: 12),
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(10),
                          borderSide: BorderSide.none,
                        ),
                        enabledBorder: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(10),
                          borderSide: BluePlateRules.outOfRange(c.text, max)
                              ? const BorderSide(color: Color(0xFFFFB4A8), width: 2)
                              : BorderSide.none,
                        ),
                        focusedBorder: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(10),
                          borderSide: const BorderSide(color: Colors.white, width: 2),
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ),
        );
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('${l10n.bluePlateTitle} (${l10n.optional})', style: context.text.titleSmall),
            const SizedBox(height: 2),
            Text(l10n.qatarAddressHint, style: context.text.bodySmall),
            const SizedBox(height: AppSpace.xs),
            // The plate reads zone, street, building from the left in both languages, like the real one on the wall.
            Directionality(
              textDirection: TextDirection.ltr,
              child: DecoratedBox(
                key: const ValueKey('blue-plate'),
                decoration: BoxDecoration(color: bluePlateColor, borderRadius: BorderRadius.circular(AppRadius.input)),
                child: Padding(
                  padding: const EdgeInsets.all(5),
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      border: Border.all(color: Colors.white.withValues(alpha: 0.9), width: 2),
                      borderRadius: BorderRadius.circular(AppRadius.sm),
                    ),
                    child: IntrinsicHeight(
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          box('zone', zone, l10n.zoneNumber, BluePlateRules.zoneMax, TextInputAction.next),
                          const VerticalDivider(width: 1, thickness: 1, color: Colors.white38),
                          box('street', street, l10n.streetNumber, BluePlateRules.streetMax, TextInputAction.next),
                          const VerticalDivider(width: 1, thickness: 1, color: Colors.white38),
                          box(
                            'building',
                            building,
                            l10n.buildingNumber,
                            BluePlateRules.buildingMax,
                            TextInputAction.done,
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
            for (final m in messages)
              Padding(
                padding: const EdgeInsets.only(top: AppSpace.xxs),
                child: Text(m, style: context.text.bodySmall?.copyWith(color: context.palette.danger)),
              ),
          ],
        );
      },
    );
  }
}

/// "Zone 45 · Street 820 · Building 12" on a small blue chip (order page). Nothing when there is no plate.
class BluePlateLine extends StatelessWidget {
  const BluePlateLine({super.key, required this.plate});
  final BluePlate? plate;

  @override
  Widget build(BuildContext context) {
    final p = plate;
    if (p == null || p.isEmpty) return const SizedBox.shrink();
    final l10n = context.l10n;
    final text = p.line(
      zone: l10n.zoneNumber,
      street: l10n.streetNumber,
      building: l10n.buildingNumber,
      unit: l10n.bluePlateUnit,
    );
    return Semantics(
      label: '${l10n.bluePlateTitle}: $text',
      excludeSemantics: true,
      child: Container(
        key: const ValueKey('blue-plate-line'),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        decoration: BoxDecoration(color: bluePlateColor, borderRadius: BorderRadius.circular(AppRadius.sm)),
        child: Text(
          text,
          style: context.text.labelLarge?.copyWith(
            color: Colors.white,
            fontWeight: FontWeight.w600,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ),
    );
  }
}
