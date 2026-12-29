// Ready-made kits («باقات جاهزة»): what the add button says, how many the stepper offers, a cart that holds only kits, and an order's kit
// lines kept together under the kit's name.
import 'package:albahar_customer/features/cart/domain/cart_models.dart';
import 'package:albahar_customer/features/kits/domain/kit_models.dart';
import 'package:albahar_customer/features/orders/domain/order_models.dart';
import 'package:flutter_test/flutter_test.dart';

import '../../helpers/fakes.dart';
import '../../qa/customer_fixtures.dart';

Map<String, dynamic> kitJson({
  String id = 'k1',
  bool available = true,
  int availableQuantity = 5,
  int? perCustomer,
  int? left,
  String saving = '15.00',
  double percent = 12.5,
}) => {
  'id': id,
  'slug': 'kitchen-starter',
  'name': 'Kitchen starter kit',
  'description': 'Everything for a first kitchen.',
  'image_url': null,
  'images': <String>[],
  'items': [
    {
      'product_id': 'p1',
      'slug': 'p1',
      'variant_id': 'v1',
      'name': 'Non-stick pan',
      'variant_name': '28 cm',
      'image_url': null,
      'quantity': 2,
      'unit_price': money('30.00'),
      'rating': {'average': 4.5, 'count': 12},
    },
    {
      'product_id': 'p2',
      'slug': 'p2',
      'variant_id': 'v2',
      'name': 'Dish rack',
      'variant_name': null,
      'image_url': null,
      'quantity': 1,
      'unit_price': money('60.00'),
      'rating': {'average': 0, 'count': 0},
    },
  ],
  'items_count': 3,
  'price': money('105.00'),
  'components_total': money('120.00'),
  'saving': money(saving),
  'saving_percent': percent,
  'available': available,
  'available_quantity': availableQuantity,
  'limit': {'per_customer': perCustomer, 'left': left},
  'ends_at': '2027-01-31T23:59:00+03:00',
  'share_url': 'https://example.test/kits/kitchen-starter',
};

void main() {
  group('a kit', () {
    test('reads the server card: items, price against the products one by one, and the saving', () {
      final k = Kit.fromJson(kitJson());
      expect(k.items, hasLength(2));
      expect(k.itemsCount, 3);
      expect(k.price.formatted, 'QAR 105.00');
      expect(k.componentsTotal.formatted, 'QAR 120.00');
      expect(k.saves, isTrue);
      expect(k.items.first.ratingAverage, 4.5);
      expect(k.items.first.ratingCount, 12);
      expect(k.endsAt, isNotNull);
    });

    test('the badge says a whole percent, or the money when the saving is under one percent, or nothing', () {
      expect(Kit.fromJson(kitJson()).savingBadgePercent, 13);
      expect(Kit.fromJson(kitJson(percent: 0.4, saving: '0.50')).savingBadgePercent, isNull);
      expect(Kit.fromJson(kitJson(percent: 0.4, saving: '0.50')).saves, isTrue, reason: 'said in money instead');
      expect(Kit.fromJson(kitJson(percent: 0, saving: '0.00')).saves, isFalse);
    });

    test('the add button: available, sold out at the branch, or the customer limit reached (counting the cart)', () {
      expect(Kit.fromJson(kitJson()).state(), KitState.available);
      expect(Kit.fromJson(kitJson(available: false, availableQuantity: 0)).state(), KitState.soldOut);
      expect(
        Kit.fromJson(kitJson(availableQuantity: 2)).state(2),
        KitState.soldOut,
        reason: 'the cart holds the last two',
      );
      expect(Kit.fromJson(kitJson(perCustomer: 2, left: 0)).state(), KitState.limitReached);
      expect(Kit.fromJson(kitJson(perCustomer: 2, left: 2)).state(1), KitState.available);
      expect(Kit.fromJson(kitJson(perCustomer: 2, left: 2)).state(2), KitState.limitReached);
    });

    test('the stepper offers what the branch can put together, within the limit, less the cart, never below zero', () {
      expect(Kit.fromJson(kitJson()).maxToAdd(), 5);
      expect(Kit.fromJson(kitJson(perCustomer: 3, left: 3)).maxToAdd(), 3);
      expect(Kit.fromJson(kitJson(perCustomer: 3, left: 3)).maxToAdd(1), 2);
      expect(Kit.fromJson(kitJson(availableQuantity: 1)).maxToAdd(4), 0);
    });
  });

  group('the cart', () {
    Map<String, dynamic> kitLine({String? issue, bool available = true}) => {
      'id': 'ck1',
      'kit_id': 'k1',
      'kit': kitJson(),
      'quantity': 2,
      'unit_price': money('105.00'),
      'line_total': money('210.00'),
      'saving': money('30.00'),
      'available': available,
      'issue': issue,
      'price_changed': false,
    };

    test('a cart with only kits is not empty and can go to checkout; the badge counts the kits', () {
      final cart = Cart.fromJson({
        ...cartJson(),
        'items': <Object>[],
        'items_count': null,
        'kits': [kitLine()],
        'kit_savings': money('30.00'),
      });
      expect(cart.items, isEmpty);
      expect(cart.isEmpty, isFalse);
      expect(cart.canCheckout, isTrue);
      expect(cart.itemsCount, 2);
      expect(cart.kitQuantity('k1'), 2);
      expect(cart.kitSavings?.formatted, 'QAR 30.00');
    });

    test('a kit that can no longer be bought holds checkout back', () {
      final cart = Cart.fromJson({
        ...cartJson(),
        'kits': [kitLine(issue: 'unavailable', available: false)],
      });
      expect(cart.kits.single.hasIssue, isTrue);
      expect(cart.hasIssues, isTrue);
      expect(cart.canCheckout, isFalse);
    });

    test('no kit savings when nothing is saved, and an older cart without kits reads as before', () {
      final cart = Cart.fromJson({...cartJson(), 'kit_savings': money('0.00')});
      expect(cart.kitSavings, isNull);
      expect(cart.kits, isEmpty);
      expect(cart.itemsCount, 2);
    });
  });

  group('an order', () {
    Map<String, dynamic> line(String id, {String? bundle}) => {
      'id': id,
      'product_id': 'p-$id',
      'variant_id': 'v-$id',
      'name': 'Line $id',
      'variant_name': null,
      'image_url': null,
      'quantity': 1,
      'unit_price': money('10.00'),
      'line_total': money('10.00'),
      'fulfillment_id': 'f1',
      if (bundle != null) 'kit': {'bundle_id': bundle, 'kit_id': 'k1', 'name': 'Kitchen starter kit', 'kits': 2},
    };

    test('the lines of one kit stay together, at the place of the first, with what the kit saved', () {
      final order = Order.fromJson({
        ...orderDetail('o1'),
        'items': [line('a'), line('b', bundle: 'B1'), line('c'), line('d', bundle: 'B1')],
        'kits': [
          {'bundle_id': 'B1', 'kit_id': 'k1', 'name': 'Kitchen starter kit', 'kits': 2, 'saving': money('30.00')},
        ],
      });
      expect(order.kits, hasLength(1));
      final rows = groupByKit<OrderItem>(order.items, (i) => i.kit, kits: order.kits);
      expect(rows, hasLength(3));
      expect(rows[0], isA<OrderLineRow<OrderItem>>());
      final kit = rows[1] as OrderKitRow<OrderItem>;
      expect(kit.name, 'Kitchen starter kit');
      expect(kit.kits, 2);
      expect(kit.saving?.formatted, 'QAR 30.00');
      expect(kit.items.map((i) => i.id), ['b', 'd']);
      expect((rows[2] as OrderLineRow<OrderItem>).item.id, 'c');
    });

    test('an order without kits keeps every line on its own', () {
      final order = Order.fromJson(orderDetail('o1'));
      final rows = groupByKit<OrderItem>(order.items, (i) => i.kit, kits: order.kits);
      expect(rows.every((r) => r is OrderLineRow<OrderItem>), isTrue);
      expect(order.rating, isNull);
    });
  });
}
