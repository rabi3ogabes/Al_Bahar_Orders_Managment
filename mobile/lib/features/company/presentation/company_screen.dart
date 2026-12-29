import 'dart:async';

import 'package:albahar_customer/core/l10n/l10n.dart';
import 'package:albahar_customer/core/network/api_exception.dart';
import 'package:albahar_customer/core/theme/tokens.dart';
import 'package:albahar_customer/core/utils/haptics.dart';
import 'package:albahar_customer/core/utils/phone.dart';
import 'package:albahar_customer/core/utils/qatar_time.dart';
import 'package:albahar_customer/core/widgets/app_button.dart';
import 'package:albahar_customer/core/widgets/app_text_field.dart';
import 'package:albahar_customer/core/widgets/common.dart';
import 'package:albahar_customer/core/widgets/skeleton.dart';
import 'package:albahar_customer/core/widgets/state_views.dart';
import 'package:albahar_customer/features/auth/presentation/state/session_controller.dart';
import 'package:albahar_customer/features/company/data/company_repository.dart';
import 'package:albahar_customer/features/company/domain/company_models.dart';
import 'package:albahar_customer/features/company/domain/company_rules.dart';
import 'package:albahar_customer/features/company/presentation/company_words.dart';
import 'package:albahar_customer/features/company/presentation/state/company_providers.dart';
import 'package:albahar_customer/features/fawran/presentation/fawran_payment_screen.dart';
import 'package:albahar_customer/features/orders/data/invoice_delivery.dart';
import 'package:albahar_customer/features/orders/domain/claim_models.dart';
import 'package:albahar_customer/features/orders/presentation/widgets/claim_photo_source.dart';
import 'package:albahar_customer/features/profile/presentation/addresses_screen.dart';
import 'package:albahar_customer/features/profile/presentation/state/profile_providers.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart' show DateFormat;

/// The company account page (docs/api/COMPANY_ACCOUNTS.md): apply and follow the application; once approved, the company's colleagues, its
/// account and its monthly statements.
class CompanyScreen extends ConsumerWidget {
  const CompanyScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final home = ref.watch(companyHomeProvider);
    return Scaffold(
      appBar: AppBar(title: Text(l10n.accountCompany)),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(companyHomeProvider);
          await ref.read(companyHomeProvider.future).catchError((_) => CompanyHome.off);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(AppSpace.gutter, AppSpace.md, AppSpace.gutter, AppSpace.xxl),
          children: [
            ContentWidth(
              child: home.when(
                skipLoadingOnRefresh: true,
                loading: () => const Skeleton(height: 320, radius: AppRadius.card),
                error: (e, _) =>
                    ErrorState(error: e, compact: true, onRetry: () => ref.invalidate(companyHomeProvider)),
                data: (h) => CompanyBody(home: h),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// What the page shows for where the customer stands.
class CompanyBody extends StatefulWidget {
  const CompanyBody({super.key, required this.home});
  final CompanyHome home;

  @override
  State<CompanyBody> createState() => _CompanyBodyState();
}

class _CompanyBodyState extends State<CompanyBody> {
  bool _applyAgain = false;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final home = widget.home;
    final view = CompanyRules.viewOf(home);
    final application = home.application;
    final children = <Widget>[
      for (final invitation in home.invitations) ...[_InvitationCard(invitation: invitation), const Gap(AppSpace.md)],
      ...switch (view) {
        CompanyView.off => [
          EmptyState(
            key: const ValueKey('company-off'),
            icon: Icons.business_outlined,
            title: l10n.companyOffTitle,
            message: l10n.companyOffText,
          ),
        ],
        CompanyView.apply => [const _Intro(), const Gap(AppSpace.lg), const _ApplyForm(application: null)],
        CompanyView.review => [_ApplicationStatus(application: application!, view: view)],
        CompanyView.changes => [
          _ApplicationStatus(application: application!, view: view),
          const Gap(AppSpace.lg),
          _ApplyForm(application: application),
        ],
        CompanyView.declined => [
          _ApplicationStatus(application: application!, view: view),
          const Gap(AppSpace.md),
          if (_applyAgain)
            const _ApplyForm(application: null)
          else
            AppButton(
              key: const ValueKey('company-apply-again'),
              label: l10n.companyApplyAgain,
              icon: Icons.refresh_rounded,
              onPressed: () => setState(() => _applyAgain = true),
            ),
        ],
        CompanyView.member => [_Dashboard(company: home.company!)],
        CompanyView.suspended => [_Suspended(company: home.company!)],
      },
    ];
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: children);
  }
}

class _Intro extends StatelessWidget {
  const _Intro();

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final perks = [
      (Icons.sell_outlined, l10n.companyPerkPrices, l10n.companyPerkPricesText),
      (Icons.groups_outlined, l10n.companyPerkTeam, l10n.companyPerkTeamText),
      (Icons.receipt_long_outlined, l10n.companyPerkInvoices, l10n.companyPerkInvoicesText),
      (Icons.account_balance_wallet_outlined, l10n.companyPerkAccount, l10n.companyPerkAccountText),
    ];
    return SurfaceCard(
      color: context.palette.brassTint,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            l10n.companyEyebrow.toUpperCase(),
            style: context.text.labelSmall?.copyWith(color: context.palette.brassDeep),
          ),
          const Gap(AppSpace.xxs),
          Text(l10n.companyIntroTitle, style: context.text.titleLarge),
          const Gap(AppSpace.xs),
          Text(l10n.companyIntroText, style: context.text.bodyMedium),
          const Gap(AppSpace.md),
          for (final (icon, title, text) in perks)
            Padding(
              padding: const EdgeInsets.only(bottom: AppSpace.sm),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(icon, color: context.palette.brassDeep),
                  const Gap(AppSpace.sm),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(title, style: context.text.titleSmall),
                        Text(text, style: context.text.bodySmall),
                      ],
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _ApplicationStatus extends StatelessWidget {
  const _ApplicationStatus({required this.application, required this.view});
  final CompanyApplication application;
  final CompanyView view;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final reason = application.reason;
    return SurfaceCard(
      key: const ValueKey('company-application-status'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(l10n.companyStatusTitle, style: context.text.titleMedium)),
              StatusChip(
                label: application.statusLabel.isEmpty ? application.status : application.statusLabel,
                tone: companyStatusTone(view),
                dense: true,
              ),
            ],
          ),
          const Gap(AppSpace.xs),
          Text(application.nameEn, style: context.text.titleSmall),
          Text(application.crNumber, style: context.text.bodySmall, textDirection: TextDirection.ltr),
          const Gap(AppSpace.sm),
          Text(companyStatusText(l10n, view), style: context.text.bodyMedium),
          if (reason != null && reason.isNotEmpty) ...[
            const Gap(AppSpace.sm),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(AppSpace.sm),
              decoration: BoxDecoration(color: context.palette.surfaceMuted, borderRadius: AppRadius.inputAll),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(l10n.companyStatusReason, style: context.text.labelMedium),
                  const Gap(AppSpace.xxs),
                  Text(reason, style: context.text.bodyMedium),
                ],
              ),
            ),
          ],
          if (application.submittedAt != null) ...[
            const Gap(AppSpace.sm),
            Text(
              '${l10n.companyStatusSent} ${QatarTime.date(application.submittedAt, context.localeCode)}',
              style: context.text.bodySmall,
            ),
          ],
        ],
      ),
    );
  }
}

/// The application form: a first one, or the same application sent back for changes.
class _ApplyForm extends ConsumerStatefulWidget {
  const _ApplyForm({required this.application});
  final CompanyApplication? application;

  @override
  ConsumerState<_ApplyForm> createState() => _ApplyFormState();
}

class _ApplyFormState extends ConsumerState<_ApplyForm> {
  late final TextEditingController _nameEn;
  late final TextEditingController _nameAr;
  late final TextEditingController _cr;
  late final TextEditingController _contact;
  late final TextEditingController _phone;
  late final TextEditingController _email;
  String? _addressId;
  String? _spend;
  PickedPhoto? _document;
  String? _documentProblem;
  bool _busy = false;
  bool _picking = false;
  bool _showProblems = false;
  Map<String, String> _server = const {};

  @override
  void initState() {
    super.initState();
    final user = ref.read(sessionControllerProvider).user;
    final draft = CompanyDraft.from(
      widget.application,
      name: user?.name ?? '',
      phone: user?.phone ?? '',
      email: user?.email ?? '',
      addressId: ref.read(defaultAddressProvider)?.id,
    );
    _nameEn = TextEditingController(text: draft.nameEn);
    _nameAr = TextEditingController(text: draft.nameAr);
    _cr = TextEditingController(text: draft.crNumber);
    _contact = TextEditingController(text: draft.contactName);
    _phone = TextEditingController(text: draft.contactPhone);
    _email = TextEditingController(text: draft.contactEmail);
    _addressId = draft.addressId;
    _spend = draft.monthlySpend;
  }

  @override
  void dispose() {
    for (final c in [_nameEn, _nameAr, _cr, _contact, _phone, _email]) {
      c.dispose();
    }
    super.dispose();
  }

  CompanyDraft get _draft => CompanyDraft(
    nameEn: _nameEn.text,
    nameAr: _nameAr.text,
    crNumber: _cr.text,
    contactName: _contact.text,
    contactPhone: _phone.text,
    contactEmail: _email.text,
    addressId: _addressId ?? ref.read(defaultAddressProvider)?.id,
    monthlySpend: _spend,
  );

  /// The sentence under [field]: the server's own words first, then the form's check once the customer tried to send it.
  String? _error(AppLocalizations l10n, String apiField, CompanyField field) {
    final server = _server[apiField];
    if (server != null) return server;
    if (!_showProblems) return null;
    final problem = CompanyRules.problems(_draft)[field];
    return problem == null ? null : companyFieldProblem(l10n, problem);
  }

  void _edited(String field) {
    if (_server.containsKey(field)) setState(() => _server = Map.of(_server)..remove(field));
  }

  Future<void> _pick(Future<List<PickedPhoto>> Function(ClaimPhotoSource source) take) async {
    if (_picking || _busy) return;
    setState(() => _picking = true);
    try {
      final picked = await take(ref.read(claimPhotoSourceProvider));
      if (!mounted || picked.isEmpty) return;
      final problem = CompanyRules.documentProblem(picked.first);
      Haptics.tap();
      setState(() {
        _server = Map.of(_server)..remove('document');
        if (problem == null) {
          _document = picked.first;
          _documentProblem = null;
        } else {
          _documentProblem = problem;
        }
      });
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _picking = false);
    }
  }

  Future<void> _submit() async {
    final l10n = context.l10n;
    final draft = _draft;
    if (CompanyRules.problems(draft).isNotEmpty) {
      Haptics.warning();
      setState(() => _showProblems = true);
      return;
    }
    setState(() => _busy = true);
    try {
      await ref.read(companyRepositoryProvider).apply(CompanyRules.fields(draft), document: _document);
      if (!mounted) return;
      Haptics.success();
      showInfoSnack(context, widget.application == null ? l10n.companyApplySent : l10n.companyApplyResent);
      ref.invalidate(companyHomeProvider);
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.errors.isNotEmpty) {
        setState(() => _server = {for (final entry in e.errors.entries) entry.key: entry.value.first});
      }
      showErrorSnack(context, e);
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final changes = widget.application != null;
    final addressError = _error(l10n, 'address_id', CompanyField.addressId);
    final spendError = _error(l10n, 'monthly_spend', CompanyField.monthlySpend);
    final docError =
        _server['document'] ??
        switch (_documentProblem) {
          'type' => l10n.companyErrDocTypeApp,
          'size' => l10n.companyErrDocSize,
          _ => null,
        };
    final optional = '(${l10n.companyOptional})';

    return SurfaceCard(
      key: const ValueKey('company-apply-form'),
      child: AutofillGroup(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(changes ? l10n.companyApplyTitleChanges : l10n.companyApplyTitle, style: context.text.titleMedium),
            const Gap(AppSpace.xxs),
            Text(l10n.companyApplyText, style: context.text.bodySmall),
            const Gap(AppSpace.md),
            AppTextField(
              key: const ValueKey('company-name-en'),
              controller: _nameEn,
              label: l10n.companyFieldNameEn,
              textCapitalization: TextCapitalization.words,
              textInputAction: TextInputAction.next,
              maxLength: 160,
              errorText: _error(l10n, 'name_en', CompanyField.nameEn),
              onChanged: (_) => _edited('name_en'),
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('company-name-ar'),
              controller: _nameAr,
              label: '${l10n.companyFieldNameAr} $optional',
              textInputAction: TextInputAction.next,
              maxLength: 160,
              errorText: _server['name_ar'],
              onChanged: (_) => _edited('name_ar'),
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('company-cr'),
              controller: _cr,
              label: l10n.companyFieldCr,
              helper: l10n.companyFieldCrHint,
              textInputAction: TextInputAction.next,
              maxLength: 32,
              forceLtr: true,
              errorText: _error(l10n, 'cr_number', CompanyField.crNumber),
              onChanged: (_) => _edited('cr_number'),
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('company-contact'),
              controller: _contact,
              label: l10n.companyFieldContact,
              textCapitalization: TextCapitalization.words,
              textInputAction: TextInputAction.next,
              autofillHints: const [AutofillHints.name],
              maxLength: 120,
              errorText: _error(l10n, 'contact_name', CompanyField.contactName),
              onChanged: (_) => _edited('contact_name'),
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('company-phone'),
              controller: _phone,
              label: l10n.companyFieldPhone,
              prefix: '+974 ',
              keyboardType: TextInputType.phone,
              textInputAction: TextInputAction.next,
              autofillHints: const [AutofillHints.telephoneNumberNational],
              forceLtr: true,
              errorText: _error(l10n, 'contact_phone', CompanyField.contactPhone),
              onChanged: (_) => _edited('contact_phone'),
            ),
            const Gap(AppSpace.sm),
            AppTextField(
              key: const ValueKey('company-email'),
              controller: _email,
              label: l10n.companyFieldEmail,
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.done,
              autofillHints: const [AutofillHints.email],
              forceLtr: true,
              errorText: _error(l10n, 'contact_email', CompanyField.contactEmail),
              onChanged: (_) => _edited('contact_email'),
            ),
            const Gap(AppSpace.md),
            Text(l10n.companyFieldAddress, style: context.text.labelLarge),
            const Gap(AppSpace.xs),
            _AddressChoice(
              addressId: _addressId,
              error: addressError,
              onChanged: (id) => setState(() {
                _addressId = id;
                _server = Map.of(_server)..remove('address_id');
              }),
            ),
            const Gap(AppSpace.md),
            Text(l10n.companyFieldSpend, style: context.text.labelLarge),
            const Gap(AppSpace.xs),
            Wrap(
              spacing: AppSpace.xs,
              runSpacing: AppSpace.xs,
              children: [
                for (final band in CompanyRules.spendBands)
                  ChoiceChip(
                    key: ValueKey('company-spend-$band'),
                    label: Text(companySpendLabel(l10n, band)),
                    selected: _spend == band,
                    onSelected: (_) => setState(() {
                      _spend = band;
                      _server = Map.of(_server)..remove('monthly_spend');
                    }),
                  ),
              ],
            ),
            if (spendError != null)
              Padding(
                padding: const EdgeInsets.only(top: AppSpace.xxs),
                child: Text(spendError, style: context.text.bodySmall?.copyWith(color: context.palette.danger)),
              ),
            const Gap(AppSpace.md),
            Text('${l10n.companyFieldDocument} $optional', style: context.text.labelLarge),
            const Gap(AppSpace.xxs),
            Text(l10n.companyDocHintApp, style: context.text.bodySmall),
            const Gap(AppSpace.xs),
            if (_document != null)
              Row(
                children: [
                  Icon(Icons.image_outlined, color: context.palette.success),
                  const Gap(AppSpace.xs),
                  Expanded(child: Text(_document!.name, maxLines: 1, overflow: TextOverflow.ellipsis)),
                  TextButton(
                    onPressed: _busy ? null : () => setState(() => _document = null),
                    child: Text(l10n.companyDocRemove),
                  ),
                ],
              )
            else ...[
              if (widget.application?.hasDocument ?? false)
                Padding(
                  padding: const EdgeInsets.only(bottom: AppSpace.xs),
                  child: Text(l10n.companyDocKept, style: context.text.bodySmall),
                ),
              Wrap(
                spacing: AppSpace.sm,
                runSpacing: AppSpace.xs,
                children: [
                  OutlinedButton.icon(
                    onPressed: _picking || _busy ? null : () => unawaited(_pick((s) => s.camera())),
                    icon: const Icon(Icons.photo_camera_outlined),
                    label: Text(l10n.companyDocTakePhoto),
                  ),
                  OutlinedButton.icon(
                    onPressed: _picking || _busy ? null : () => unawaited(_pick((s) => s.gallery(1))),
                    icon: const Icon(Icons.photo_library_outlined),
                    label: Text(l10n.companyDocPickPhoto),
                  ),
                ],
              ),
            ],
            if (docError != null)
              Padding(
                padding: const EdgeInsets.only(top: AppSpace.xxs),
                child: Text(docError, style: context.text.bodySmall?.copyWith(color: context.palette.danger)),
              ),
            const Gap(AppSpace.xxs),
            Row(
              children: [
                Icon(Icons.lock_outline_rounded, size: 14, color: context.palette.muted),
                const Gap(AppSpace.xxs),
                Expanded(child: Text(l10n.companyDocPrivate, style: context.text.bodySmall)),
              ],
            ),
            const Gap(AppSpace.lg),
            AppButton(
              key: const ValueKey('company-apply-send'),
              label: changes ? l10n.companyApplyResend : l10n.companyApplySend,
              loading: _busy,
              onPressed: _busy ? null : () => unawaited(_submit()),
            ),
            const Gap(AppSpace.xs),
            Text(l10n.companyApplyReviewNote, style: context.text.bodySmall, textAlign: TextAlign.center),
          ],
        ),
      ),
    );
  }
}

class _AddressChoice extends ConsumerWidget {
  const _AddressChoice({required this.addressId, required this.onChanged, this.error});
  final String? addressId;
  final String? error;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final addresses = ref.watch(addressesProvider);
    final list = addresses.value ?? const [];
    final address = list.where((a) => a.id == addressId).firstOrNull ?? ref.watch(defaultAddressProvider);

    Future<void> pick() async {
      final id = await showAddressPicker(context);
      if (id != null) onChanged(id);
    }

    if (addresses.isLoading && address == null) return const Skeleton(height: 72, radius: AppRadius.card);
    final border = error == null ? null : Border.all(color: context.palette.danger);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        DecoratedBox(
          decoration: BoxDecoration(border: border, borderRadius: AppRadius.inputAll),
          child: SurfaceCard(
            onTap: () => unawaited(pick()),
            child: Row(
              children: [
                Icon(
                  address == null ? Icons.add_location_alt_outlined : Icons.location_on_outlined,
                  color: context.palette.brass,
                ),
                const Gap(AppSpace.sm),
                Expanded(
                  child: address == null
                      ? Text(l10n.selectAddressFirst, style: context.text.titleSmall)
                      : Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(address.label ?? address.recipientName, style: context.text.titleSmall),
                            Text(
                              address.summary(
                                zone: l10n.zoneNumber,
                                street: l10n.streetNumber,
                                building: l10n.buildingNumber,
                                unit: l10n.unitNumber,
                                separator: context.localeCode == 'ar' ? '، ' : ', ',
                              ),
                              style: context.text.bodySmall,
                            ),
                          ],
                        ),
                ),
                Text(l10n.change, style: context.text.labelLarge?.copyWith(color: context.colors.primary)),
              ],
            ),
          ),
        ),
        if (error != null)
          Padding(
            padding: const EdgeInsets.only(top: AppSpace.xxs),
            child: Text(error!, style: context.text.bodySmall?.copyWith(color: context.palette.danger)),
          ),
      ],
    );
  }
}

/// "Gulf Hotels invited you to their company account": join, or not now.
class _InvitationCard extends ConsumerStatefulWidget {
  const _InvitationCard({required this.invitation});
  final CompanyInvitation invitation;

  @override
  ConsumerState<_InvitationCard> createState() => _InvitationCardState();
}

class _InvitationCardState extends ConsumerState<_InvitationCard> {
  String? _busy;

  Future<void> _answer(bool accept) async {
    final l10n = context.l10n;
    setState(() => _busy = accept ? 'accept' : 'decline');
    try {
      final repo = ref.read(companyRepositoryProvider);
      accept ? await repo.acceptInvitation(widget.invitation.id) : await repo.declineInvitation(widget.invitation.id);
      if (!mounted) return;
      accept ? Haptics.success() : Haptics.tap();
      showInfoSnack(context, accept ? l10n.companyInviteJoined : l10n.companyInviteDeclined);
      ref.invalidate(companyHomeProvider);
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final i = widget.invitation;
    return SurfaceCard(
      key: ValueKey('company-invitation-${i.id}'),
      color: context.palette.brassTint,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(Icons.mail_outline_rounded, color: context.palette.brassDeep),
              const Gap(AppSpace.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(l10n.companyInviteTitle(i.companyName ?? ''), style: context.text.titleSmall),
                    Text(l10n.companyInviteAs(companyRoleLabel(l10n, i.role)), style: context.text.bodySmall),
                    Text(companyRoleText(l10n, i.role), style: context.text.bodySmall),
                  ],
                ),
              ),
            ],
          ),
          const Gap(AppSpace.sm),
          Row(
            children: [
              Expanded(
                child: AppButton(
                  key: ValueKey('company-invitation-accept-${i.id}'),
                  label: l10n.companyInviteAccept,
                  loading: _busy == 'accept',
                  onPressed: _busy != null ? null : () => unawaited(_answer(true)),
                ),
              ),
              const Gap(AppSpace.sm),
              Expanded(
                child: AppButton.secondary(
                  label: l10n.companyInviteDecline,
                  onPressed: _busy != null ? null : () => unawaited(_answer(false)),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Suspended extends StatelessWidget {
  const _Suspended({required this.company});
  final CompanyInfo company;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return SurfaceCard(
      key: const ValueKey('company-suspended'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: Text(company.name, style: context.text.titleMedium)),
              StatusChip(label: l10n.companySuspended, tone: StatusTone.warning, dense: true),
            ],
          ),
          const Gap(AppSpace.sm),
          Text(l10n.companySuspendedText, style: context.text.bodyMedium),
          const Gap(AppSpace.md),
          AppButton.secondary(
            label: l10n.companyContactUs,
            icon: Icons.support_agent_outlined,
            onPressed: () => unawaited(context.push('/support')),
          ),
        ],
      ),
    );
  }
}

/// An approved company: what it gets, then its colleagues, its account and its statements (the last two for its admins).
class _Dashboard extends StatefulWidget {
  const _Dashboard({required this.company});
  final CompanyInfo company;

  @override
  State<_Dashboard> createState() => _DashboardState();
}

class _DashboardState extends State<_Dashboard> {
  int _tab = 0;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final c = widget.company;
    final discount = c.discountLabel;
    final tabs = [
      l10n.companyTabMembers,
      if (c.canViewAccount) ...[l10n.companyTabAccount, l10n.companyTabStatement],
    ];
    final tab = _tab < tabs.length ? _tab : 0;
    Widget fact(IconData icon, String label, String value) => Padding(
      padding: const EdgeInsets.only(top: AppSpace.sm),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 20, color: context.palette.brassDeep),
          const Gap(AppSpace.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: context.text.labelMedium),
                Text(value, style: context.text.bodyMedium),
              ],
            ),
          ),
        ],
      ),
    );

    return Column(
      key: const ValueKey('company-dashboard'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SurfaceCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                l10n.companyEyebrow.toUpperCase(),
                style: context.text.labelSmall?.copyWith(color: context.palette.brassDeep),
              ),
              const Gap(AppSpace.xxs),
              Text(c.name, style: context.text.titleLarge),
              Text(c.crNumber, style: context.text.bodySmall, textDirection: TextDirection.ltr),
              const Gap(AppSpace.xs),
              Wrap(
                spacing: AppSpace.xs,
                children: [
                  StatusChip(label: companyRoleLabel(l10n, c.role), tone: StatusTone.accent, dense: true),
                  if (c.isOwner) StatusChip(label: l10n.companyOwner, dense: true),
                ],
              ),
              fact(
                Icons.sell_outlined,
                l10n.companyFactPrices,
                discount != null ? l10n.companyFactPricesValue(discount) : l10n.companyFactPricesSpecial,
              ),
              fact(Icons.receipt_long_outlined, l10n.companyFactInvoices, l10n.companyFactInvoicesValue),
              fact(
                Icons.account_balance_wallet_outlined,
                l10n.companyFactOnAccount,
                c.onAccountEnabled ? l10n.companyFactOnAccountValue('${c.termsDays}') : l10n.companyFactOnAccountOff,
              ),
              const Gap(AppSpace.sm),
              Text(l10n.companyHowToOrder, style: context.text.bodySmall),
            ],
          ),
        ),
        const Gap(AppSpace.md),
        if (tabs.length > 1) ...[
          SegmentedButton<int>(
            key: const ValueKey('company-tabs'),
            segments: [for (var i = 0; i < tabs.length; i++) ButtonSegment(value: i, label: Text(tabs[i]))],
            selected: {tab},
            showSelectedIcon: false,
            onSelectionChanged: (s) {
              Haptics.tap();
              setState(() => _tab = s.first);
            },
          ),
          const Gap(AppSpace.md),
        ],
        switch (tab) {
          1 => const _AccountPanel(),
          2 => const _StatementPanel(),
          _ => _MembersPanel(company: c),
        },
      ],
    );
  }
}

class _MembersPanel extends ConsumerStatefulWidget {
  const _MembersPanel({required this.company});
  final CompanyInfo company;

  @override
  ConsumerState<_MembersPanel> createState() => _MembersPanelState();
}

class _MembersPanelState extends ConsumerState<_MembersPanel> {
  final _phone = TextEditingController();
  String _role = 'buyer';
  String? _busy;
  String? _phoneError;

  @override
  void dispose() {
    _phone.dispose();
    super.dispose();
  }

  /// Runs [action] once at a time, says [done] when it worked and reloads what changed.
  Future<void> _run(String key, Future<void> Function() action, String done, {bool home = false}) async {
    if (_busy != null) return;
    setState(() => _busy = key);
    try {
      await action();
      if (!mounted) return;
      Haptics.success();
      showInfoSnack(context, done);
      ref.invalidate(companyMembersProvider);
      if (home) ref.invalidate(companyHomeProvider);
    } catch (e) {
      if (mounted) showErrorSnack(context, e);
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  Future<void> _invite() async {
    final l10n = context.l10n;
    final phone = QatarPhone.toE164(_phone.text);
    if (phone == null) {
      setState(() => _phoneError = l10n.companyErrPhone);
      return;
    }
    setState(() => _phoneError = null);
    await _run('invite', () => ref.read(companyRepositoryProvider).invite(phone, _role), l10n.companyMembersInvited);
    if (mounted && _busy == null) _phone.clear();
  }

  Future<void> _remove(CompanyMember m) async {
    final l10n = context.l10n;
    final name = m.name ?? l10n.companyMembersNoName;
    final ok = await confirmAction(
      context,
      title: l10n.companyMembersRemoveTitle(name),
      message: l10n.companyMembersRemoveText,
      confirmLabel: l10n.companyMembersRemove,
      destructive: true,
    );
    if (!ok || !mounted) return;
    await _run(
      'remove-${m.id}',
      () => ref.read(companyRepositoryProvider).removeMember(m.id),
      l10n.companyMembersRemoved,
    );
  }

  Future<void> _leave() async {
    final l10n = context.l10n;
    final ok = await confirmAction(
      context,
      title: l10n.companyMembersLeaveTitle(widget.company.name),
      message: l10n.companyMembersLeaveText,
      confirmLabel: l10n.companyMembersLeave,
      destructive: true,
    );
    if (!ok || !mounted) return;
    await _run('leave', () => ref.read(companyRepositoryProvider).leave(), l10n.companyMembersLeft, home: true);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final me = widget.company;
    final members = ref.watch(companyMembersProvider);
    return members.when(
      skipLoadingOnRefresh: true,
      loading: () => const Skeleton(height: 200, radius: AppRadius.card),
      error: (e, _) => ErrorState(error: e, compact: true, onRetry: () => ref.invalidate(companyMembersProvider)),
      data: (list) => Column(
        key: const ValueKey('company-members'),
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SurfaceCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    Expanded(child: Text(l10n.companyMembersTitle, style: context.text.titleMedium)),
                    Text(
                      l10n.companyMembersCount('${list.members.length}', '${list.maxMembers}'),
                      style: context.text.bodySmall,
                    ),
                  ],
                ),
                for (final m in list.members) _memberRow(context, m, me),
              ],
            ),
          ),
          if (list.invitations.isNotEmpty) ...[
            const Gap(AppSpace.md),
            SurfaceCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(l10n.companyMembersPending, style: context.text.titleSmall),
                  for (final i in list.invitations)
                    ListTile(
                      key: ValueKey('company-pending-${i.id}'),
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.hourglass_empty_rounded),
                      title: Text(
                        i.phone == null ? '' : QatarPhone.display(i.phone!),
                        textDirection: TextDirection.ltr,
                        textAlign: context.localeCode == 'ar' ? TextAlign.end : TextAlign.start,
                      ),
                      subtitle: Text(
                        [
                          companyRoleLabel(l10n, i.role),
                          if (i.expiresAt != null)
                            l10n.companyMembersExpires(QatarTime.date(i.expiresAt, context.localeCode)),
                        ].join(' · '),
                      ),
                      trailing: me.canManageMembers
                          ? TextButton(
                              onPressed: _busy != null
                                  ? null
                                  : () => unawaited(
                                      _run(
                                        'revoke-${i.id}',
                                        () => ref.read(companyRepositoryProvider).revokeInvitation(i.id),
                                        l10n.companyMembersRevoked,
                                      ),
                                    ),
                              child: Text(l10n.companyMembersRevoke),
                            )
                          : null,
                    ),
                ],
              ),
            ),
          ],
          if (me.canManageMembers) ...[
            const Gap(AppSpace.md),
            SurfaceCard(
              key: const ValueKey('company-invite'),
              child: CompanyRules.canInviteMore(list)
                  ? Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(l10n.companyMembersInviteTitle, style: context.text.titleSmall),
                        const Gap(AppSpace.xxs),
                        Text(l10n.companyMembersInviteText, style: context.text.bodySmall),
                        const Gap(AppSpace.sm),
                        AppTextField(
                          key: const ValueKey('company-invite-phone'),
                          controller: _phone,
                          label: l10n.companyMembersPhone,
                          prefix: '+974 ',
                          keyboardType: TextInputType.phone,
                          forceLtr: true,
                          errorText: _phoneError,
                          onChanged: (_) {
                            if (_phoneError != null) setState(() => _phoneError = null);
                          },
                        ),
                        const Gap(AppSpace.sm),
                        Wrap(
                          spacing: AppSpace.xs,
                          children: [
                            for (final role in CompanyRules.roles)
                              ChoiceChip(
                                key: ValueKey('company-invite-role-$role'),
                                label: Text(companyRoleLabel(l10n, role)),
                                selected: _role == role,
                                onSelected: (_) => setState(() => _role = role),
                              ),
                          ],
                        ),
                        const Gap(AppSpace.xxs),
                        Text(companyRoleText(l10n, _role), style: context.text.bodySmall),
                        const Gap(AppSpace.sm),
                        AppButton(
                          key: const ValueKey('company-invite-send'),
                          label: l10n.companyMembersInvite,
                          icon: Icons.person_add_alt_1_outlined,
                          loading: _busy == 'invite',
                          onPressed: _busy != null ? null : () => unawaited(_invite()),
                        ),
                      ],
                    )
                  : Text(l10n.companyMembersFull, style: context.text.bodyMedium),
            ),
          ],
          if (!me.isOwner) ...[
            const Gap(AppSpace.md),
            AppButton.ghost(
              key: const ValueKey('company-leave'),
              label: l10n.companyMembersLeave,
              icon: Icons.logout_rounded,
              onPressed: _busy != null ? null : () => unawaited(_leave()),
            ),
          ],
        ],
      ),
    );
  }

  Widget _memberRow(BuildContext context, CompanyMember m, CompanyInfo me) {
    final l10n = context.l10n;
    final name = m.name ?? l10n.companyMembersNoName;
    final subtitle = [
      if (m.phone != null) QatarPhone.display(m.phone!),
      if (m.joinedAt != null) l10n.companyMembersSince(QatarTime.date(m.joinedAt, context.localeCode)),
    ].join(' · ');
    return Padding(
      key: ValueKey('company-member-${m.id}'),
      padding: const EdgeInsets.only(top: AppSpace.sm),
      child: Row(
        children: [
          CircleAvatar(
            radius: 18,
            backgroundColor: context.palette.brassTint,
            child: Text(name.characters.first.toUpperCase(), style: TextStyle(color: context.palette.brassDeep)),
          ),
          const Gap(AppSpace.sm),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(m.isMe ? '$name (${l10n.companyMembersYou})' : name, style: context.text.titleSmall),
                if (subtitle.isNotEmpty) Text(subtitle, style: context.text.bodySmall),
              ],
            ),
          ),
          if (m.isOwner)
            StatusChip(label: l10n.companyOwner, tone: StatusTone.accent, dense: true)
          else if (CompanyRules.canChangeRole(m, me))
            PopupMenuButton<String>(
              key: ValueKey('company-member-menu-${m.id}'),
              enabled: _busy == null,
              tooltip: l10n.companyMembersRole,
              onSelected: (value) {
                if (value == 'remove') {
                  unawaited(_remove(m));
                } else if (value != m.role) {
                  unawaited(
                    _run(
                      'role-${m.id}',
                      () => ref.read(companyRepositoryProvider).changeRole(m.id, value),
                      l10n.companyMembersRoleChanged,
                    ),
                  );
                }
              },
              itemBuilder: (_) => [
                for (final role in CompanyRules.roles)
                  CheckedPopupMenuItem(value: role, checked: m.role == role, child: Text(companyRoleLabel(l10n, role))),
                if (CompanyRules.canRemove(m, me)) ...[
                  const PopupMenuDivider(),
                  PopupMenuItem(
                    value: 'remove',
                    child: Text(l10n.companyMembersRemoveLabel(name), style: TextStyle(color: context.palette.danger)),
                  ),
                ],
              ],
              child: Padding(
                padding: const EdgeInsets.all(AppSpace.xs),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    StatusChip(label: companyRoleLabel(l10n, m.role), dense: true),
                    const Icon(Icons.expand_more_rounded, size: 18),
                  ],
                ),
              ),
            )
          else
            StatusChip(label: companyRoleLabel(l10n, m.role), dense: true),
        ],
      ),
    );
  }
}

class _AccountPanel extends ConsumerWidget {
  const _AccountPanel();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final account = ref.watch(companyAccountProvider);
    return account.when(
      skipLoadingOnRefresh: true,
      loading: () => const Skeleton(height: 260, radius: AppRadius.card),
      error: (e, _) => ErrorState(error: e, compact: true, onRetry: () => ref.invalidate(companyAccountProvider)),
      data: (a) {
        final p = context.palette;
        Widget stat(String label, String value, {String? note, Color? color}) => Expanded(
          child: SurfaceCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: context.text.labelMedium),
                const Gap(AppSpace.xxs),
                Text(value, style: context.text.titleMedium?.copyWith(color: color)),
                if (note != null) Text(note, style: context.text.bodySmall),
              ],
            ),
          ),
        );
        return Column(
          key: const ValueKey('company-account'),
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (a.hasOverdue) ...[
              SurfaceCard(
                key: const ValueKey('company-account-overdue'),
                color: p.danger.withValues(alpha: 0.08),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(Icons.error_outline_rounded, color: p.danger),
                    const Gap(AppSpace.sm),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(l10n.companyAccountOverdueTitle(a.overdue.formatted), style: context.text.titleSmall),
                          Text(l10n.companyAccountOverdueText, style: context.text.bodySmall),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const Gap(AppSpace.sm),
            ],
            Row(
              children: [
                stat(
                  a.credit.isZero ? l10n.companyAccountBalance : l10n.companyAccountCredit,
                  a.credit.isZero ? a.balance.formatted : a.credit.formatted,
                  color: a.credit.isZero ? null : p.success,
                ),
                const Gap(AppSpace.sm),
                stat(
                  l10n.companyAccountAvailable,
                  a.available.formatted,
                  note: a.onAccountEnabled ? l10n.companyAccountLimit(a.creditLimit.formatted) : null,
                ),
              ],
            ),
            const Gap(AppSpace.sm),
            Row(
              children: [
                stat(l10n.companyAccountOverdue, a.overdue.formatted, color: a.hasOverdue ? p.danger : null),
                const Gap(AppSpace.sm),
                stat(
                  l10n.companyAccountTerms,
                  l10n.companyAccountTermsValue('${a.termsDays}'),
                  note: a.oldestDue == null
                      ? null
                      : l10n.companyAccountOldestDue(QatarTime.slotDay(a.oldestDue, context.localeCode)),
                ),
              ],
            ),
            if (!a.onAccountEnabled) ...[
              const Gap(AppSpace.sm),
              Text(l10n.companyAccountOnAccountOff, style: context.text.bodySmall),
            ],
            const Gap(AppSpace.md),
            SurfaceCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(l10n.companyAccountOpenOrders, style: context.text.titleSmall),
                  if (a.openOrders.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: AppSpace.xs),
                      child: Text(l10n.companyAccountAllSettled, style: context.text.bodySmall),
                    ),
                  for (final o in a.openOrders)
                    ListTile(
                      key: ValueKey('company-open-order-${o.orderId}'),
                      contentPadding: EdgeInsets.zero,
                      title: Text(o.number, textDirection: TextDirection.ltr),
                      subtitle: Text(
                        (o.overdue ? l10n.companyAccountWasDue : l10n.companyAccountDue)(
                          QatarTime.slotDay(o.dueDate, context.localeCode),
                        ),
                        style: context.text.bodySmall?.copyWith(color: o.overdue ? p.danger : null),
                      ),
                      trailing: Text(o.left.formatted, style: context.text.titleSmall),
                      onTap: () => unawaited(context.push('/orders/${o.orderId}')),
                    ),
                ],
              ),
            ),
            const Gap(AppSpace.md),
            _HowToPay(account: a),
          ],
        );
      },
    );
  }
}

class _HowToPay extends StatelessWidget {
  const _HowToPay({required this.account});
  final CompanyAccount account;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final to = account.payTo;
    final rows = <Widget>[
      if (to != null && to.hasMobile)
        FawranCopyRow(
          label: l10n.fawranMobileLabel,
          value: to.aliasMobile!,
          copyValue: to.mobileCompact!,
          icon: Icons.phone_iphone_rounded,
          ltr: true,
        ),
      if (to != null && to.hasIban)
        FawranCopyRow(
          label: l10n.fawranIbanLabel,
          value: to.ibanGrouped!,
          copyValue: to.ibanCompact!,
          icon: Icons.account_balance_outlined,
          ltr: true,
        ),
      if (to != null && to.accountName.isNotEmpty)
        FawranCopyRow(
          label: l10n.fawranAccountNameLabel,
          value: to.accountName,
          copyValue: to.accountName,
          icon: Icons.badge_outlined,
        ),
      if (to?.bankName case final bank? when bank.isNotEmpty)
        FawranCopyRow(label: l10n.fawranBankLabel, value: bank, copyValue: bank, icon: Icons.apartment_rounded),
      if (account.reference.isNotEmpty)
        FawranCopyRow(
          label: l10n.companyAccountReference,
          value: account.reference,
          copyValue: account.reference,
          icon: Icons.tag_rounded,
          ltr: true,
          emphasize: true,
        ),
    ];
    return SurfaceCard(
      key: const ValueKey('company-how-to-pay'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(l10n.companyAccountHowToPay, style: context.text.titleSmall),
          const Gap(AppSpace.xxs),
          Text(
            account.hasPayTo ? l10n.companyAccountHowToPayText : l10n.companyAccountNoDetails,
            style: context.text.bodySmall,
          ),
          const Gap(AppSpace.xs),
          for (var i = 0; i < rows.length; i++) ...[
            if (i > 0) Divider(height: 1, color: context.palette.line),
            rows[i],
          ],
        ],
      ),
    );
  }
}

class _StatementPanel extends ConsumerStatefulWidget {
  const _StatementPanel();

  @override
  ConsumerState<_StatementPanel> createState() => _StatementPanelState();
}

class _StatementPanelState extends ConsumerState<_StatementPanel> {
  late final List<String> _months = CompanyRules.statementMonths(CompanyRules.qatarMonth(DateTime.now()));
  late String _month = _months.first;
  String? _downloading;

  String _monthLabel(String month, String locale) {
    final parts = month.split('-');
    return DateFormat.yMMMM(locale).format(DateTime(int.parse(parts[0]), int.parse(parts[1])));
  }

  Future<void> _pdf(String lang) async {
    final l10n = context.l10n;
    setState(() => _downloading = lang);
    try {
      final bytes = await ref.read(companyRepositoryProvider).statementPdf(_month, lang);
      final delivered = await ref.read(invoiceDeliveryProvider)(bytes, CompanyRules.statementFileName(_month));
      if (!mounted) return;
      if (delivered == InvoiceDelivered.downloaded) showInfoSnack(context, l10n.companyStatementSaved);
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isNetwork) {
        showErrorSnack(context, e);
      } else {
        showInfoSnack(context, l10n.companyStatementFailed);
      }
    } catch (_) {
      if (mounted) showInfoSnack(context, l10n.companyStatementFailed);
    } finally {
      if (mounted) setState(() => _downloading = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final locale = context.localeCode;
    final statement = ref.watch(companyStatementProvider(_month));
    return Column(
      key: const ValueKey('company-statement'),
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(l10n.companyStatementTitle, style: context.text.titleMedium),
        Text(l10n.companyStatementText, style: context.text.bodySmall),
        const Gap(AppSpace.sm),
        DropdownButtonFormField<String>(
          key: const ValueKey('company-statement-month'),
          initialValue: _month,
          decoration: InputDecoration(labelText: l10n.companyStatementMonth),
          items: [for (final m in _months) DropdownMenuItem(value: m, child: Text(_monthLabel(m, locale)))],
          onChanged: (m) {
            if (m != null) setState(() => _month = m);
          },
        ),
        const Gap(AppSpace.sm),
        Row(
          children: [
            Expanded(
              child: AppButton.secondary(
                key: const ValueKey('company-statement-pdf-en'),
                label: l10n.companyStatementPdfEn,
                icon: Icons.picture_as_pdf_outlined,
                loading: _downloading == 'en',
                onPressed: _downloading != null ? null : () => unawaited(_pdf('en')),
              ),
            ),
            const Gap(AppSpace.sm),
            Expanded(
              child: AppButton.secondary(
                key: const ValueKey('company-statement-pdf-ar'),
                label: l10n.companyStatementPdfAr,
                icon: Icons.picture_as_pdf_outlined,
                loading: _downloading == 'ar',
                onPressed: _downloading != null ? null : () => unawaited(_pdf('ar')),
              ),
            ),
          ],
        ),
        const Gap(AppSpace.md),
        statement.when(
          skipLoadingOnRefresh: true,
          loading: () => const Skeleton(height: 220, radius: AppRadius.card),
          error: (e, _) =>
              ErrorState(error: e, compact: true, onRetry: () => ref.invalidate(companyStatementProvider(_month))),
          data: (s) => SurfaceCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                SummaryRow(label: l10n.companyStatementOpening, value: s.opening.formatted),
                SummaryRow(label: l10n.companyStatementDebits, value: s.totalDebits.formatted),
                SummaryRow(
                  label: l10n.companyStatementCredits,
                  value: s.totalCredits.formatted,
                  valueColor: context.palette.success,
                ),
                SummaryRow(label: l10n.companyStatementClosing, value: s.closing.formatted, emphasize: true),
                Divider(color: context.palette.line, height: AppSpace.lg),
                if (s.lines.isEmpty)
                  Text(l10n.companyStatementEmpty, style: context.text.bodySmall)
                else
                  for (final line in s.lines)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: AppSpace.xs),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(line.label, style: context.text.bodyMedium),
                                Text(
                                  [
                                    QatarTime.slotDay(line.date, locale),
                                    if (line.methodLabel != null) line.methodLabel!,
                                    if (line.reference != null) line.reference!,
                                  ].join(' · '),
                                  style: context.text.bodySmall,
                                ),
                              ],
                            ),
                          ),
                          const Gap(AppSpace.sm),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              Text(
                                line.isCredit ? '− ${line.amount.formatted}' : line.amount.formatted,
                                style: context.text.titleSmall?.copyWith(
                                  color: line.isCredit ? context.palette.success : null,
                                ),
                              ),
                              Text(
                                '${l10n.companyStatementBalance} ${line.balance.formatted}',
                                style: context.text.bodySmall,
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
