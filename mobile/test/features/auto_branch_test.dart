import 'package:albahar_customer/core/models/paginated.dart';
import 'package:albahar_customer/core/providers.dart';
import 'package:albahar_customer/features/branches/data/branch_repository.dart';
import 'package:albahar_customer/features/branches/domain/branch_models.dart';
import 'package:albahar_customer/features/branches/presentation/state/branch_providers.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

Branch _b(String id, {bool delivery = true, bool? open}) => Branch(
  id: id,
  name: id,
  deliveryEnabled: delivery,
  opening: open == null ? null : BranchOpening(isOpen: open),
);

/// The branches the shop lists (active ones only); [fail] stands for a phone that is offline.
class _Branches implements BranchRepository {
  _Branches(this.items, {this.fail = false});
  final List<Branch> items;
  final bool fail;

  @override
  Future<Paginated<Branch>> list({String? search, bool? pickup, bool? delivery, int page = 1}) async {
    if (fail) throw Exception('offline');
    return Paginated(items: items, currentPage: 1, lastPage: 1, perPage: 50, total: items.length);
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

/// Runs the automatic choice with a branch the customer picked earlier ([auto] false) and returns what is chosen after it.
Future<(String?, bool)> _afterAuto(_Branches repo, {required String storedId, bool auto = false}) async {
  SharedPreferences.setMockInitialValues({});
  final prefs = await SharedPreferences.getInstance();
  final c = ProviderContainer(
    overrides: [sharedPreferencesProvider.overrideWithValue(prefs), branchRepositoryProvider.overrideWithValue(repo)],
  );
  addTearDown(c.dispose);
  await c
      .read(preferredBranchProvider.notifier)
      .select(
        BranchRef(id: storedId, name: storedId),
        auto: auto,
      );
  try {
    await c.read(autoBranchSelectionProvider.future);
  } catch (_) {}
  return (c.read(preferredBranchIdProvider), c.read(appPreferencesProvider).preferredBranchIsAuto);
}

void main() {
  group('a branch the customer chose', () {
    test('is kept while the shop still lists it', () async {
      expect(await _afterAuto(_Branches([_b('MRK')]), storedId: 'MRK'), ('MRK', false));
    });

    test('is replaced once it is switched off (no longer listed), as an automatic pick', () async {
      expect(await _afterAuto(_Branches([_b('MRK')]), storedId: 'PRL'), ('MRK', true));
    });

    test('is kept when the list cannot be read (offline) or comes back empty', () async {
      expect(await _afterAuto(_Branches(const [], fail: true), storedId: 'PRL'), ('PRL', false));
      expect(await _afterAuto(_Branches(const []), storedId: 'PRL'), ('PRL', false));
    });
  });

  test('picks the nearest branch that delivers and is open', () {
    final list = [
      _b('closed-near', open: false),
      _b('pickup-only', delivery: false, open: true),
      _b('open-far', open: true),
    ];
    expect(pickBestBranch(list)?.id, 'open-far');
  });

  test('falls back to the nearest delivering branch when none is open, then to the first', () {
    expect(pickBestBranch([_b('a', open: false), _b('b', open: false)])?.id, 'a');
    expect(pickBestBranch([_b('p', delivery: false)])?.id, 'p');
    expect(pickBestBranch(const []), isNull);
  });
}
