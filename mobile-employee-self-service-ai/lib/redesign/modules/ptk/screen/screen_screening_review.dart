import 'package:mobile_employee_self_service/redesign/translations/tr.dart';
import 'package:flutter/material.dart';
import 'package:get/get.dart';
import 'package:intl/intl.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/controller/controller_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/model/model_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/widgets/ptk_widgets.dart';

/// Buka detail persetujuan kandidat. Selesai memutuskan → kembali (true) dan pemanggil memuat ulang.
Future<bool> openScreeningReview(int id) async {
  final r = await Get.to<bool>(() => ScreenScreeningReview(id: id), preventDuplicates: false);
  return r == true;
}

/// Label + warna status persetujuan, sama untuk semua user PTK.
(String, AppStatus) screeningReviewStatus(ScreeningReviewStatus s) => switch (s) {
      ScreeningReviewStatus.pending => ('Waiting your decision'.tr, AppStatus.pending),
      ScreeningReviewStatus.approved => ('Approved'.tr, AppStatus.approved),
      ScreeningReviewStatus.rejected => ('Rejected'.tr, AppStatus.rejected),
      ScreeningReviewStatus.cancelled => ('No longer needed'.tr, AppStatus.canceled),
    };

/// Kartu kandidat yang masih pending untuk saya (Pending approvals di tab MSS, daftar PTK): ketuk untuk membuka.
/// Approval 1 yang sudah approve tetap tampil dengan "menunggu approval 2".
class ScreeningReviewCard extends StatelessWidget {
  const ScreeningReviewCard({super.key, required this.item, required this.onTap});

  final ModelScreeningReview item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final r = item;
    final top = [r.ptkCode, if (r.sentAt != null) 'CV sent @value'.trWith({'value': ptkDay(r.sentAt!)})].whereType<String>().join(' · ');
    return EssCard(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              if (top.isNotEmpty) Text(top, style: AppText.caption),
              SizedBox(height: 2.sp),
              Text(r.candidateName, style: AppText.bodyStrong.copyWith(fontSize: 15.sp)),
              SizedBox(height: 2.sp),
              Text([r.position, r.department, r.location].whereType<String>().join(' · '), style: AppText.caption),
            ]),
          ),
          SizedBox(width: 8.sp),
          EssBadge(label: 'Candidate'.tr),
        ]),
        SizedBox(height: 8.sp),
        Row(children: [
          Expanded(
            child: Text(
              r.decidedByMe ? 'You already decided on this candidate.'.tr : 'You were asked to review this CV'.tr,
              style: AppText.caption.copyWith(fontSize: 12.5.sp, color: appInkSoft),
            ),
          ),
          Icon(Icons.chevron_right_rounded, size: 18.sp, color: appTextFaint),
        ]),
      ]),
    );
  }
}

/// Detail satu kandidat untuk diputuskan pembuat PTK atau approver-nya (canvas CandidateDetail): CV, pendidikan,
/// pengalaman, gaji, lalu Reject / Approve. Setelah diputuskan siapa pun, semua user melihatnya read only.
class ScreenScreeningReview extends StatelessWidget {
  ScreenScreeningReview({super.key, required this.id})
      : c = Get.isRegistered<ControllerScreeningReviewDetail>(tag: '$id')
            // Dibuka lagi: muat ulang, mungkin sudah diputuskan (oleh saya atau user PTK lain) sejak terakhir dibuka
            ? (Get.find<ControllerScreeningReviewDetail>(tag: '$id')..reload())
            : Get.put(ControllerScreeningReviewDetail(id), tag: '$id');

  final int id;
  final ControllerScreeningReviewDetail c;

  Future<void> _decide(Future<bool> Function() action) async {
    // Bukan Get.back: selama toast "Candidate approved" terbuka, Get.back hanya menutup toast-nya dan halaman tetap di sini.
    if (await action()) Get.key.currentState?.pop(true);
  }

  @override
  Widget build(BuildContext context) {
    return Obx(() {
      final d = c.item.value;
      if (d == null) {
        return EssScaffold(
          onRefresh: c.load,
          header: EssHeader(eyebrow: 'PTK · Candidate'.tr, title: 'Candidate'),
          children: [
            if (c.isLoading.value)
              const LoadingView(count: 3, itemHeight: 120)
            else
              ErrorView(title: "Couldn't load this candidate".tr, message: c.error.value ?? "The server didn't respond. Try again.".tr, onRetry: c.load),
          ],
        );
      }
      final r = d.item;
      final (label, status) = screeningReviewStatus(r.status);
      return EssScaffold(
        onRefresh: c.load,
        header: EssHeader(
          eyebrow: [r.ptkCode, 'Candidate'.tr].whereType<String>().join(' · '),
          titleWidget: Text(r.candidateName, style: AppText.display.copyWith(fontSize: 32.sp)),
          subtitle: [r.position, r.department, r.location].whereType<String>().join(' · '),
          bottom: EssBadge(label: r.canDecide ? label : (r.pending ? 'Waiting'.tr : label), color: status.color, background: status.background),
        ),
        bottomBar: r.canDecide
            ? EssBottomBar(children: [
                EssButton(label: 'Reject'.tr, variant: EssButtonVariant.dangerOutline, onPressed: () => _decide(c.reject)),
                EssButton(label: 'Approve'.tr, onPressed: () => _decide(c.approve)),
              ])
            : null,
        children: [
          SizedBox(height: 4.sp),
          _decision(d),
          if (d.hasCv) ...[
            EssButton(label: 'View CV'.tr, icon: Icons.description_outlined, variant: EssButtonVariant.secondary, onPressed: c.openCv),
            SizedBox(height: 10.sp),
          ],
          PtkSection(
              title: 'Profile form'.tr,
              children: _rows([
                // Semua isian Profile Form kandidat saat melamar (trn_candidate + trn_applied_candidate), urut seperti di form.
                // Baris yang kosong tidak tampil. Gender dari application form (trn_candidate_detail): tidak ditampilkan.
                ('Name'.tr, r.candidateName),
                ('Email'.tr, d.email),
                ('Phone'.tr, d.phone),
                ('Date of birth'.tr, d.birthDate == null ? null : '@value · @value2 yrs'.trWith({'value': DateFormat('d MMM y').format(d.birthDate!), 'value2': '${_age(d.birthDate!)}'})),
                ('Domicile'.tr, d.domicile),
                ('Last education'.tr, d.lastEducation),
                ('Fresh graduate'.tr, d.freshGraduate ? 'Yes'.tr : 'No'.tr),
                ('Years of experience'.tr, d.yearsExperience == null ? null : _n(d.yearsExperience!)),
                ('Position experience'.tr, d.positionExperience),
                ('Last company'.tr, d.lastCompany),
              ])),
          // Education, Work experience dan Salary dari application form (trn_candidate_detail, trn_candidate_job_experience),
          // akan dihapus dari API: hanya data profile form yang ditampilkan.
          // PtkSection(
          //     title: 'Education'.tr,
          //     children: _rows([
          //       ('Level'.tr, [d.educationLevel, d.major].whereType<String>().join(' · ')),
          //       ('Institution'.tr, d.institution),
          //       ('Faculty'.tr, d.faculty),
          //       ('Years'.tr, [d.yearStart, d.yearEnd].whereType<String>().join(' – ')),
          //       ('GPA', d.gpa?.toStringAsFixed(2)),
          //     ])),
          // PtkSection(
          //   title: 'Work experience'.tr,
          //   children: [
          //     if (d.jobs.isEmpty) Text('No work experience filled in.'.tr, style: AppText.caption),
          //     for (var i = 0; i < d.jobs.length; i++) _JobRow(d.jobs[i], last: i == d.jobs.length - 1),
          //   ],
          // ),
          // PtkSection(
          //     title: 'Salary'.tr,
          //     children: _rows([
          //       ('Current'.tr, d.currentSalary == null ? null : Format.rupiah(d.currentSalary)),
          //       ('Expected'.tr, d.expectedSalary == null ? null : Format.rupiah(d.expectedSalary)),
          //     ])),
          PtkSection(
            title: 'Sent to'.tr,
            caption: 'HR sent the CV to these users. The first of them to approve or reject decides.'.tr,
            children: _rows([
              // label dari API: PTK creator / PTK approver / User
              for (final u in d.users) (u.levelLabel.tr, _userValue(u)),
            ]),
          ),
          SizedBox(height: 24.sp),
        ],
      );
    });
  }

  /// Menunggu: siapa saja yang bisa memutuskan. Sudah diputuskan: siapa, kapan, alasannya.
  Widget _decision(ModelScreeningReviewDetail d) {
    final r = d.item;
    if (r.pending) {
      final since = r.sentAt == null ? '' : 'Waiting since @value. '.trWith({'value': ptkDate(r.sentAt!)});
      if (r.decidedByMe) {
        // siapa yang masih ditunggu: user lain yang belum memutuskan
        final waiting = {for (final u in d.users) if (u.decision == null) u.levelLabel}.join(', ');
        final when = r.myDecidedAt == null ? '' : DateFormat('d MMM y · HH:mm').format(r.myDecidedAt!);
        return EssInfoNote(
            waiting.isEmpty
                ? 'You approved on @value.'.trWith({'value': when})
                : 'You approved on @value. Waiting for @label.'.trWith({'value': when, 'label': waiting}),
            top: 0, bottom: 18.sp);
      }
      if (!r.canDecide) return EssInfoNote('@sinceThe candidate is no longer in process.'.trWith({'since': since}), top: 0, bottom: 18.sp);
      return EssInfoNote('@sinceThe first of the users to approve or reject decides.'.trWith({'since': since}), top: 0, bottom: 18.sp);
    }
    if (r.status == ScreeningReviewStatus.cancelled) {
      return EssInfoNote('No decision is needed any more: the candidate left the process or HR removed screening.'.tr, top: 0, bottom: 18.sp);
    }
    final approved = r.status == ScreeningReviewStatus.approved;
    return PtkSection(
      title: approved ? 'Approved'.tr : 'Rejected'.tr,
      caption: approved ? 'The candidate moved on to the next step.'.tr : 'The recruitment of this candidate ended.'.tr,
      children: _rows([
        ('Decided by'.tr, r.decidedByName),
        ('When'.tr, r.decidedAt == null ? null : DateFormat('EEE d MMM y · HH:mm').format(r.decidedAt!)),
        if (!approved) ('Reason'.tr, d.reason),
      ]),
    );
  }

  /// Nama user + keputusannya sendiri, mis. "Budi · Approved 21 Nov, 10:02".
  static String _userValue(ScreeningReviewUser u) {
    if (u.decision == null) return u.label;
    final what = u.decision == 'approved' ? 'Approved'.tr : 'Rejected'.tr;
    final when = u.decidedAt == null ? '' : ' ${DateFormat('d MMM, HH:mm').format(u.decidedAt!)}';
    return '${u.label} · $what$when';
  }

  static List<Widget> _rows(List<(String, String?)> rows) {
    final shown = rows.where((x) => (x.$2 ?? '').trim().isNotEmpty).toList();
    if (shown.isEmpty) return [Text('Not filled in.'.tr, style: AppText.caption)];
    return [for (var i = 0; i < shown.length; i++) PtkInfoRow(label: shown[i].$1, value: shown[i].$2!, divider: i < shown.length - 1)];
  }

  static int _age(DateTime born) {
    final now = DateTime.now();
    return now.year - born.year - ((now.month < born.month || (now.month == born.month && now.day < born.day)) ? 1 : 0);
  }

  static String _n(num v) => v == v.roundToDouble() ? '${v.round()}' : '$v';
}

/// Satu pengalaman kerja. Tidak dipakai selama Work experience (application form) di-comment di atas.
// ignore: unused_element
class _JobRow extends StatelessWidget {
  // ignore: unused_element_parameter
  const _JobRow(this.j, {this.last = false});

  final CandidateJob j;
  final bool last;

  static String? _month(String? ym) {
    final d = ym == null ? null : DateTime.tryParse('$ym-01');
    return d == null ? ym : DateFormat('MMM y').format(d);
  }

  @override
  Widget build(BuildContext context) {
    final period = [_month(j.start), _month(j.end) ?? 'now'].whereType<String>().join(' – ');
    return Container(
      padding: EdgeInsets.symmetric(vertical: 10.sp),
      decoration: BoxDecoration(border: last ? null : const Border(bottom: BorderSide(color: appSurfaceMuted))),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(j.position ?? '-', style: AppText.bodyStrong),
        SizedBox(height: 2.sp),
        Text([j.company, j.location].whereType<String>().join(' · '), style: AppText.caption),
        if (j.start != null) Text(period, style: AppText.caption),
        if ((j.duties ?? '').isNotEmpty) ...[SizedBox(height: 4.sp), Text(j.duties!, style: AppText.body)],
      ]),
    );
  }
}
