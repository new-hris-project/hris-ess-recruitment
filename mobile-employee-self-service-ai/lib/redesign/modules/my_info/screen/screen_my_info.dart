import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/model/model_user.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/controller/controller_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/development/model/model_development.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_online.dart';
import 'package:mobile_employee_self_service/redesign/modules/my_info/services/service_my_info.dart';
import 'package:mobile_employee_self_service/redesign/modules/navigation/screen/screen_main.dart';
import 'package:mobile_employee_self_service/redesign/utils/controller_utils.dart';

/// "7 yr 6 mo" dari tanggal mulai sampai hari ini.
String tenure(DateTime? from, {DateTime? now}) {
  if (from == null) return '-';
  final n = now ?? DateTime.now();
  var months = (n.year - from.year) * 12 + n.month - from.month - (n.day < from.day ? 1 : 0);
  if (months < 0) months = 0;
  final y = months ~/ 12, m = months % 12;
  return [if (y > 0) '@value yr'.trWith({'value': '$y'}), if (m > 0 || y == 0) '@value mo'.trWith({'value': '$m'})].join(' ');
}

/// My Info. General info dari data login; masa kerja, data pribadi, riwayat jabatan dan pendidikan dari server
/// ([MyInfoApi]) setiap kali dibuka. KPI belum ada (In development).
class ControllerMyInfo extends GetxController {
  final extra = Rxn<ModelMyInfoExtra>();
  final loading = false.obs;
  final error = RxnString();

  @override
  void onInit() {
    load();
    super.onInit();
  }

  Future<void> load() async {
    final nik = Session.user?.nik;
    if (nik == null) return;
    loading.value = true;
    error.value = null;
    try {
      extra.value = await MyInfoApi.instance.extra(nik);
    } catch (e) {
      error.value = '$e';
    } finally {
      loading.value = false;
    }
  }
}

ControllerMyInfo get _c => findOrPutController(() => ControllerMyInfo());

/// KPI belum dikerjakan: hanya status In development, tanpa angka.
EssDevNote get _kpiDevNote => EssDevNote(title: 'KPI is in development'.tr, message: 'Your KPI shows here once the monthly KPI upload is connected.'.tr);

/// My Info (canvas MyInfo): ringkasan masa kerja, general info, KPI, IDP/Talent, riwayat jabatan, pendidikan.
class ScreenMyInfo extends StatefulWidget {
  const ScreenMyInfo({super.key});

  @override
  State<ScreenMyInfo> createState() => _ScreenMyInfoState();
}

class _ScreenMyInfoState extends State<ScreenMyInfo> {
  // Chip di header melompat ke bagian: General info, KPI, IDP (Development), History.
  final _keys = List.generate(4, (_) => GlobalKey());
  int _chip = 0;

  void _jump(int i) {
    setState(() => _chip = i);
    final ctx = _keys[i].currentContext;
    if (ctx != null) Scrollable.ensureVisible(ctx, duration: const Duration(milliseconds: 300), curve: Curves.easeOut);
  }

  void _openGeneral() => Get.to(() => const ScreenGeneralInfo());

  @override
  Widget build(BuildContext context) {
    final c = _c;
    final u = Session.user;
    final joined = Format.parse(u?.tglBergabung);
    return Obx(() {
      final x = c.extra.value;
      return EssScaffold(
        onRefresh: c.load,
        header: EssHeader(
          bright: true,
          titleWidget: Row(children: [
            Container(
              width: 56.sp,
              height: 56.sp,
              alignment: Alignment.center,
              decoration: BoxDecoration(shape: BoxShape.circle, color: appBlueBright, border: Border.all(color: appOnDarkLine, width: 2)),
              child: Text(EssAvatar.initialsOf(u?.nama), style: AppText.badge.copyWith(fontSize: 18.sp, color: appOnDark)),
            ),
            SizedBox(width: 14.sp),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('MY INFO'.tr, style: AppText.eyebrow),
                SizedBox(height: 2.sp),
                Text(u?.nama ?? '-', style: AppText.display.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w500)),
                Text([u?.namaJabatan, if (u?.nik != null) 'NIK ${u!.nik}'].whereType<String>().where((x) => x.trim().isNotEmpty).join(' · '), style: AppText.label.copyWith(color: appOnDarkMuted)),
              ]),
            ),
          ]),
          bottom: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Container(
              padding: EdgeInsets.only(top: 12.sp),
              decoration: const BoxDecoration(border: Border(top: BorderSide(color: appOnDarkCardLine))),
              child: Row(children: [
                for (final (label, value) in [
                  ('Since joining'.tr, tenure(joined)),
                  ('At location'.tr, x?.atLocation ?? '-'),
                  ('At job level'.tr, x?.atJobLevel ?? '-'),
                  ('Age'.tr, x?.birthDate == null ? '-' : '${_age(x!.birthDate!)}'),
                ])
                  Expanded(child: EssHeaderStat(label, value)),
              ]),
            ),
            SizedBox(height: 14.sp),
            EssChipBar(labels: ['General info'.tr, 'KPI', 'IDP', 'History'], selected: _chip, onDark: true, onSelected: _jump),
          ]),
        ),
        children: [
          _Section(key: _keys[0], title: 'General info'.tr, action: 'See all'.tr, onAction: _openGeneral, first: true, children: [
            EssCard(
              onTap: _openGeneral,
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                _Grid([
                  ('Employee ID'.tr, u?.nik ?? '-'),
                  ('Department'.tr, u?.namaOrganisasi ?? '-'),
                  ('Location'.tr, u?.namaLokasi ?? '-'),
                  ('Joining date'.tr, joined == null ? '-' : DateFormat('d MMM y').format(joined)),
                ]),
                Divider(height: 24.sp, color: appSurfaceMuted),
                Row(children: [
                  Expanded(child: Text('Contact, personal & employment details'.tr, style: AppText.label.copyWith(color: appBlue, fontWeight: FontWeight.w500))),
                  Icon(Icons.chevron_right_rounded, size: 18.sp, color: appBlue),
                ]),
              ]),
            ),
          ]),
          _Section(key: _keys[1], title: 'KPI', children: [_kpiDevNote]),
          _Development(key: _keys[2]),
          if (x == null && c.loading.value)
            Padding(key: _keys[3], padding: EdgeInsets.only(top: 20.sp), child: const LoadingView(count: 3, itemHeight: 56))
          else if (x == null && c.error.value != null)
            Padding(
                key: _keys[3], padding: EdgeInsets.only(top: 20.sp), child: ErrorView(title: "Couldn't load your history".tr, message: c.error.value!, onRetry: c.load))
          else if (x != null) ...[
            _Section(key: _keys[3], title: 'Job history'.tr, children: [
              if (x.jobs.isEmpty) Text('No job history yet.'.tr, style: AppText.label),
              for (final (i, j) in x.jobs.indexed) _JobStep(j, current: i == 0, last: i == x.jobs.length - 1),
            ]),
            _Section(title: 'Education & experience'.tr, children: [
              if (x.education.isEmpty) Text('No education or experience yet.'.tr, style: AppText.label),
              for (final j in x.education) _EduRow(j),
            ]),
          ],
          SizedBox(height: 16.sp),
        ],
      );
    });
  }
}

/// Umur dalam tahun penuh.
int _age(DateTime born, {DateTime? now}) {
  final n = now ?? DateTime.now();
  return n.year - born.year - ((n.month < born.month || (n.month == born.month && n.day < born.day)) ? 1 : 0);
}

/// Dua kolom label kecil + nilai (canvas MyInfo general info, GeneralInfo Employment/Personal).
class _Grid extends StatelessWidget {
  const _Grid(this.items);

  final List<(String, String)> items;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(builder: (context, box) {
      final w = (box.maxWidth - 12.sp) / 2;
      return Wrap(spacing: 12.sp, runSpacing: 14.sp, children: [
        for (final (label, value) in items)
          SizedBox(
            width: w,
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(label, style: AppText.caption),
              SizedBox(height: 2.sp),
              Text(value, style: AppText.bodyStrong),
            ]),
          ),
      ]);
    });
  }
}

class _Section extends StatelessWidget {
  const _Section({super.key, required this.title, required this.children, this.action, this.onAction, this.first = false});

  final String title;
  final List<Widget> children;
  final String? action;
  final VoidCallback? onAction;
  final bool first;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(top: first ? 4.sp : 20.sp),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Padding(
          padding: EdgeInsets.only(bottom: 8.sp),
          child: Row(children: [
            Expanded(child: Text(title, style: AppText.title.copyWith(fontSize: 17.sp, fontWeight: FontWeight.w600))),
            if (action != null) InkWell(onTap: onAction, child: Text(action!, style: AppText.label.copyWith(color: appBlue))),
          ]),
        ),
        ...children,
      ]),
    );
  }
}

/// Satu jabatan di timeline (canvas MyInfo · Job history): titik gelap untuk jabatan sekarang.
class _JobStep extends StatelessWidget {
  const _JobStep(this.j, {required this.current, required this.last});

  final ModelJob j;
  final bool current;
  final bool last;

  @override
  Widget build(BuildContext context) {
    return IntrinsicHeight(
      child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        SizedBox(
          width: 12.sp,
          child: Column(children: [
            SizedBox(height: 4.sp),
            Container(width: 12.sp, height: 12.sp, decoration: BoxDecoration(shape: BoxShape.circle, color: current ? appInk : appLineStrong)),
            if (!last) Expanded(child: Container(width: 2, color: appLine)),
          ]),
        ),
        SizedBox(width: 12.sp),
        Expanded(
          child: Padding(
            padding: EdgeInsets.only(bottom: 14.sp),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(j.title, style: AppText.bodyStrong),
              SizedBox(height: 2.sp),
              Text(j.place, style: AppText.caption),
              SizedBox(height: 2.sp),
              Text(j.period, style: AppText.caption),
            ]),
          ),
        ),
      ]),
    );
  }
}

/// Pendidikan / pengalaman (canvas MyInfo): ikon dokumen, judul, tempat, tahun.
class _EduRow extends StatelessWidget {
  const _EduRow(this.j);

  final ModelJob j;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: appSurfaceMuted))),
      child: Row(children: [
        Container(
          width: 34.sp,
          height: 34.sp,
          decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
          child: Icon(Icons.description_outlined, size: 18.sp, color: appInkSoft),
        ),
        SizedBox(width: 12.sp),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(j.title, style: AppText.bodyStrong),
            Text(j.place, style: AppText.caption),
          ]),
        ),
        SizedBox(width: 8.sp),
        Text(j.period, style: AppText.caption),
      ]),
    );
  }
}

/// IDP dan Talent saya dari data Informance di HP (data asli, bukan contoh).
/// Online mode (bawaan): program IDP/Talent dibaca dari server saat My Info dibuka,
/// tidak menunggu My Task dibuka lebih dulu.
class _Development extends StatefulWidget {
  const _Development({super.key});

  @override
  State<_Development> createState() => _DevelopmentState();
}

class _DevelopmentState extends State<_Development> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !InformanceStore.to.onlineMode.value) return;
      for (final k in ProgramKind.values) {
        InformanceOnline.to.load(k);
      }
    });
  }

  void _openMyTask(ProgramKind kind) {
    findOrPutController(() => ControllerMyTask()).setKind(kind);
    findOrPutController(() => ControllerMain()).open(ControllerMain.myTask);
    Get.until((r) => r.isFirst);
  }

  @override
  Widget build(BuildContext context) {
    final store = InformanceStore.to;
    return Obx(() {
      final programs = [
        for (final k in ProgramKind.values)
          if (store.myProgram(k) case final p?) p
      ];
      final loading = store.onlineMode.value && InformanceOnline.to.loading.isNotEmpty;
      return _Section(
        title: 'Development'.tr,
        action: programs.isEmpty ? null : 'Open My Task'.tr,
        onAction: programs.isEmpty ? null : () => _openMyTask(programs.first.kind),
        children: [
          if (programs.isEmpty)
            Text(
                loading
                    ? 'Loading...'.tr
                    : store.needsDownload
                        ? 'Your IDP and Talent Development show here after Download data.'.tr
                        : 'You have no IDP or Talent Development program yet.'.tr,
                style: AppText.label)
          else
            for (final p in programs) _ProgramCard(p: p, onTap: () => _openMyTask(p.kind)),
        ],
      );
    });
  }
}

/// Kartu program (canvas MyInfo · Development): judul, mentor, progres, dan target terisi per periode.
class _ProgramCard extends StatelessWidget {
  const _ProgramCard({required this.p, required this.onTap});

  final InfProgram p;
  final VoidCallback onTap;

  static String _range(String? from, String? to) {
    final a = DateTime.tryParse(from ?? ''), b = DateTime.tryParse(to ?? '');
    if (a == null || b == null) return '';
    return a.year == b.year ? '${DateFormat('MMM').format(a)} – ${DateFormat('MMM y').format(b)}' : '${DateFormat('MMM y').format(a)} – ${DateFormat('MMM y').format(b)}';
  }

  @override
  Widget build(BuildContext context) {
    final store = InformanceStore.to;
    final idp = p.kind == ProgramKind.idp;
    final targets = store.targetsOf(p.id);
    final done = targets.where(store.targetDone).length;
    final progress = store.progress(p.id).clamp(0, 1).toDouble();
    final extra = idp ? _range(p.start, p.end) : '@done of @targetsCount targets'.trWith({'done': '$done', 'targetsCount': '${targets.length}'});
    String count(TargetPeriod period) {
      final list = targets.where((t) => t.period == period).toList();
      if (list.isEmpty) return '–';
      return '${list.where((t) => store.currentEntry(t) != null).length}/${list.length}';
    }

    return EssCard(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${idp ? 'IDP' : 'Talent Development'.tr} · ${p.title}', style: AppText.bodyStrong),
              SizedBox(height: 2.sp),
              Text(['${idp ? 'Mentor' : 'Leader'} ${p.mentorName}', if (extra.isNotEmpty) extra].join(' · '), style: AppText.caption),
            ]),
          ),
          SizedBox(width: 10.sp),
          Text('${(progress * 100).round()}%', style: AppText.hero.copyWith(color: appInk, fontSize: 24.sp)),
        ]),
        SizedBox(height: 10.sp),
        ClipRRect(
          borderRadius: BorderRadius.circular(radiusPill),
          child: LinearProgressIndicator(value: progress, minHeight: 6.sp, color: appBlueBright, backgroundColor: appLine),
        ),
        SizedBox(height: 10.sp),
        Row(children: [
          for (final (label, period) in [('Today'.tr, TargetPeriod.daily), ('Week'.tr, TargetPeriod.weekly), ('Month'.tr, TargetPeriod.monthly), (idp ? 'Periodic'.tr : 'Final'.tr, TargetPeriod.periodic)])
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(label, style: AppText.caption),
                SizedBox(height: 2.sp),
                Text(count(period), style: AppText.bodyStrong.copyWith(fontSize: 15.sp)),
              ]),
            ),
        ]),
      ]),
    );
  }
}

/// General info (canvas GeneralInfo): Employment, Contact, Personal. Data login dari HP; tanggal lahir, jenis kelamin,
/// email pribadi dan status karyawan dari server ([MyInfoApi]). Tidak bisa diubah di sini.
class ScreenGeneralInfo extends StatelessWidget {
  const ScreenGeneralInfo({super.key});

  @override
  Widget build(BuildContext context) {
    final ModelUser? u = Session.user;
    final joined = Format.parse(u?.tglBergabung);
    final c = _c;
    String v(String? s) => (s ?? '').trim().isEmpty ? '-' : s!.trim();
    return Obx(() {
      final x = c.extra.value;
      return EssScaffold(
        header: EssHeader(
          topCenter: Text('General info'.tr, style: AppText.label.copyWith(color: appOnDarkFaint)),
          titleWidget: Row(children: [
            EssAvatar(initials: EssAvatar.initialsOf(u?.nama), size: 48, onDark: true),
            SizedBox(width: 12.sp),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(u?.nama ?? '-', style: AppText.display.copyWith(fontSize: 22.sp, fontWeight: FontWeight.w400)),
                Text([u?.namaJabatan, u?.namaOrganisasi].whereType<String>().where((s) => s.isNotEmpty).join(' · '), style: AppText.caption.copyWith(color: appOnDarkFaint)),
              ]),
            ),
          ]),
          bottom: Wrap(spacing: 6.sp, runSpacing: 6.sp, children: [
            for (final t in [if (u?.nik != null) 'NIK ${u!.nik}', if (x?.employmentType != null) x!.employmentType!, if (joined != null) tenure(joined)])
              EssBadge(label: t, color: appOnDark, background: appOnDarkCard),
          ]),
        ),
        children: [
          _InfoCard(
            title: 'Employment'.tr,
            child: _Grid([
              ('Job level'.tr, v(u?.namaTingkatJabatan)),
              ('Location'.tr, v(u?.namaLokasi)),
              ('Joining date'.tr, joined == null ? v(u?.tglBergabung) : DateFormat('d MMM y').format(joined)),
              ('Department'.tr, v(u?.namaOrganisasi)),
            ]),
          ),
          _InfoCard(
            title: 'Contact'.tr,
            child: Column(children: [
              for (final (i, (icon, label, value)) in [
                (Icons.mail_outline_rounded, 'Office email'.tr, v(u?.email)),
                (Icons.mail_outline_rounded, 'Personal email'.tr, v(x?.personalEmail)),
                (Icons.phone_outlined, 'Phone'.tr, v(u?.noTelp)),
              ].indexed)
                Container(
                  padding: EdgeInsets.symmetric(vertical: 8.sp),
                  decoration: BoxDecoration(border: i < 2 ? const Border(bottom: BorderSide(color: appSurfaceMuted)) : null),
                  child: Row(children: [
                    Container(
                      width: 32.sp,
                      height: 32.sp,
                      decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
                      child: Icon(icon, size: 16.sp, color: appInkSoft),
                    ),
                    SizedBox(width: 10.sp),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(label, style: AppText.caption),
                        Text(value, style: AppText.bodyStrong),
                      ]),
                    ),
                  ]),
                ),
            ]),
          ),
          _InfoCard(
            title: 'Personal'.tr,
            child: _Grid([
              ('Date of birth'.tr, x?.birthDate == null ? '-' : '@value · @value2 yrs'.trWith({'value': DateFormat('d MMM y').format(x!.birthDate!), 'value2': '${_age(x.birthDate!)}'})),
              ('Gender'.tr, v(x?.gender)),
            ]),
          ),
          SizedBox(height: 2.sp),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Padding(padding: EdgeInsets.only(top: 2.sp), child: Icon(Icons.info_outline_rounded, size: 14.sp, color: appTextMuted)),
            SizedBox(width: 8.sp),
            Expanded(child: Text('From the HR system. Ask HR to correct anything wrong.'.tr, style: AppText.caption)),
          ]),
          SizedBox(height: 16.sp),
        ],
      );
    });
  }
}

/// Kartu berjudul huruf kapital kecil (canvas GeneralInfo: EMPLOYMENT, CONTACT, PERSONAL).
class _InfoCard extends StatelessWidget {
  const _InfoCard({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return EssCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(title.toUpperCase(), style: AppText.caption.copyWith(letterSpacing: 0.7, fontWeight: FontWeight.w600)),
        SizedBox(height: 10.sp),
        child,
      ]),
    );
  }
}

/// My KPI (canvas Kpi). Belum dikerjakan: hanya status In development, tanpa angka.
class ScreenKpi extends StatelessWidget {
  const ScreenKpi({super.key});

  @override
  Widget build(BuildContext context) {
    return EssScaffold(
      header: EssHeader(
        bright: true,
        inDevelopment: true,
        title: 'My KPI'.tr,
        subtitle: 'Key performance indicators'.tr,
      ),
      children: [_kpiDevNote],
    );
  }
}
