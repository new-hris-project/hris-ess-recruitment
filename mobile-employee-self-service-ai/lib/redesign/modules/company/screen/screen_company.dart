import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/global/widget/widgets.dart';
import 'package:mobile_employee_self_service/redesign/modules/home/widgets/home_widgets.dart';
import 'package:youtube_player_flutter/youtube_player_flutter.dart';

/// Video profil perusahaan (sama dengan lib/ess_new/company_profile/screen_company_profile.dart).
const companyVideoUrl = 'https://www.youtube.com/watch?v=gmQ25QKK4ls';

/// Nilai perusahaan (First Resources "Our Core Values"): ikon, nama, arti.
List<(IconData, String, String)> get _coreValues => [
  (Icons.handshake_outlined, 'Loyalty'.tr, 'We are committed to growing our business and fulfilling our obligations to our stakeholders, including our employees, business partners, customers, and shareholders.'.tr),
  (Icons.verified_user_outlined, 'Integrity'.tr, 'We are guided by strong corporate governance and good business ethics to build a foundation of trust, reliability and honesty.'.tr),
  (Icons.task_alt_rounded, 'Diligence'.tr, 'We are focused on delivering results and achieving our goals while maintaining high standards throughout our operations.'.tr),
  (Icons.trending_up_rounded, 'Persistence'.tr, 'We have a can-do attitude in facing challenges and we seek to achieve industry best practices in our operations.'.tr),
  (Icons.favorite_border_rounded, 'Care'.tr, 'We value relationships and we seek to establish long-term partnerships with our people, customers, suppliers and the communities we operate in.'.tr),
];

/// Misi: ikon, isi.
List<(IconData, String)> get _mission => [
  (Icons.show_chart_rounded, 'To continuously enhance shareholder value through growth and profitability'.tr),
  (Icons.groups_outlined, 'To be an employer of choice with a high performance team geared towards business excellence'.tr),
  (Icons.speed_rounded, 'To be an efficient producer with the highest levels of productivity and lowest cost of production'.tr),
  (Icons.eco_outlined, 'To be an environmentally and socially responsible corporate citizen'.tr),
];

/// Profil perusahaan (canvas CompanyProfile): video, lalu about, visi, misi dan nilai perusahaan.
/// Teks belum ada di API, jadi ditulis di sini (dari profil resmi First Resources).
class ScreenCompanyProfile extends StatelessWidget {
  const ScreenCompanyProfile({super.key});

  @override
  Widget build(BuildContext context) {
    final id = YoutubePlayer.convertUrlToId(companyVideoUrl);
    return EssScaffold(
      header: EssHeader(
        eyebrow: 'Employee docs'.tr,
        title: 'Company Profile'.tr,
        bottom: Semantics(
          button: true,
          label: 'Play company profile video'.tr,
          child: Material(
            color: appOnDarkCard,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(radiusCard), side: const BorderSide(color: appOnDarkCardLine)),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: () => Get.to(() => const ScreenCompanyVideo()),
              child: AspectRatio(
                aspectRatio: 16 / 9,
                child: Stack(fit: StackFit.expand, children: [
                  if (id != null)
                    Image.network(
                      YoutubePlayer.getThumbnail(videoId: id, quality: ThumbnailQuality.high),
                      fit: BoxFit.cover,
                      color: appScrim,
                      colorBlendMode: BlendMode.darken,
                      errorBuilder: (_, __, ___) => const SizedBox(),
                    ),
                  Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                    Container(
                      width: 56.sp,
                      height: 56.sp,
                      decoration: const BoxDecoration(color: appWhite, shape: BoxShape.circle),
                      child: Icon(Icons.play_arrow_rounded, size: 28.sp, color: appInk),
                    ),
                    SizedBox(height: 10.sp),
                    Text('Company profile video · YouTube'.tr, style: AppText.label.copyWith(color: appOnDarkMuted)),
                  ]),
                ]),
              ),
            ),
          ),
        ),
      ),
      children: [
        // Kotak info biru yang sama dengan MSS "Insight this week"; ketuk = putar video.
        HomeInfoAside(
          icon: Icons.ondemand_video_outlined,
          title: 'Company video'.tr,
          text: 'Tap the video to play it full screen. Turn the phone sideways for a bigger picture.'.tr,
          onTap: () => Get.to(() => const ScreenCompanyVideo()),
        ),
        SizedBox(height: 10.sp),
        _InfoCard(
          title: 'About us'.tr,
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            _Grid([
              ('Established'.tr, '1992'),
              ('Listed on SGX'.tr, '2007'),
              ('Plantations'.tr, '200,000+ ha'.tr),
              ('Provinces'.tr, 'Riau, East & West Kalimantan'.tr),
            ]),
            SizedBox(height: 14.sp),
            for (final (i, t) in _about.indexed) ...[
              if (i > 0) SizedBox(height: 8.sp),
              Text(t, style: AppText.body.copyWith(color: appInkSoft)),
            ],
          ]),
        ),
        _InfoCard(
          title: 'Vision'.tr,
          child: Text('To be a leading oil palm-focused agribusiness known for its excellence.'.tr, style: AppText.bodyStrong),
        ),
        _InfoCard(
          title: 'Mission'.tr,
          child: Column(children: [
            for (final (i, (icon, text)) in _mission.indexed) _IconRow(icon: icon, title: text, last: i == _mission.length - 1),
          ]),
        ),
        _InfoCard(
          title: 'Core values'.tr,
          child: Column(children: [
            for (final (i, (icon, name, meaning)) in _coreValues.indexed) _IconRow(icon: icon, title: name, caption: meaning, last: i == _coreValues.length - 1),
          ]),
        ),
        SizedBox(height: 16.sp),
      ],
    );
  }
}

List<String> get _about => [
  ('First Resources is one of the leading palm oil producers in the region, managing over 200,000 hectares of oil palm '
      'plantations across the Riau, East Kalimantan and West Kalimantan provinces of Indonesia.').tr,
  ('Our core business activities include cultivating oil palms, harvesting the fresh fruit bunches (FFB) and milling them '
      'into crude palm oil (CPO) and palm kernel (PK). Through its refinery, fractionation, biodiesel and kernel crushing '
      'plants, the Group processes its CPO and PK into higher value palm-based products such as biodiesel, RBD olein, '
      'RBD stearin, palm kernel oil and palm kernel expeller, sold to both local and international markets.').tr,
  ('First Resources is committed to the production of sustainable palm oil: maximising output while minimising the '
      'adverse environmental and social impact from our operations.').tr,
];

/// Kartu berjudul huruf kapital kecil (sama dengan canvas GeneralInfo: EMPLOYMENT, CONTACT, PERSONAL).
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

/// Dua kolom label kecil + nilai (sama dengan canvas GeneralInfo Employment/Personal).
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

/// Baris dengan ikon di kotak abu (sama dengan canvas GeneralInfo Contact): judul, keterangan opsional.
class _IconRow extends StatelessWidget {
  const _IconRow({required this.icon, required this.title, this.caption, this.last = false});

  final IconData icon;
  final String title;
  final String? caption;
  final bool last;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(vertical: 8.sp),
      decoration: BoxDecoration(border: last ? null : const Border(bottom: BorderSide(color: appSurfaceMuted))),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Container(
          width: 32.sp,
          height: 32.sp,
          decoration: BoxDecoration(color: appSurfaceMuted, borderRadius: BorderRadius.circular(10.sp)),
          child: Icon(icon, size: 16.sp, color: appInkSoft),
        ),
        SizedBox(width: 10.sp),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: caption == null ? AppText.body.copyWith(color: appInk) : AppText.bodyStrong),
            if (caption != null) ...[SizedBox(height: 2.sp), Text(caption!, style: AppText.caption.copyWith(height: 1.45))],
          ]),
        ),
      ]),
    );
  }
}

/// Pemutar video layar penuh (canvas CompanyVideo). Perilaku sama dengan aplikasi lama:
/// langsung main dan masuk mode layar penuh.
class ScreenCompanyVideo extends StatefulWidget {
  const ScreenCompanyVideo({super.key});

  @override
  State<ScreenCompanyVideo> createState() => _ScreenCompanyVideoState();
}

class _ScreenCompanyVideoState extends State<ScreenCompanyVideo> {
  late final YoutubePlayerController _controller = YoutubePlayerController(
    initialVideoId: YoutubePlayer.convertUrlToId(companyVideoUrl) ?? '',
    flags: const YoutubePlayerFlags(autoPlay: true, mute: false, forceHD: true),
  );

  @override
  void initState() {
    super.initState();
    _controller.addListener(() {
      if (mounted) setState(() {});
    });
    Future.delayed(const Duration(milliseconds: 300), () {
      if (mounted) _controller.toggleFullScreenMode();
    });
  }

  @override
  void dispose() {
    _controller.dispose();
    SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp]);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final full = _controller.value.isFullScreen;
    return Scaffold(
      backgroundColor: appInk,
      body: YoutubePlayerBuilder(
        player: YoutubePlayer(controller: _controller, showVideoProgressIndicator: true, progressIndicatorColor: appWhite),
        builder: (context, player) => full
            ? SizedBox.expand(child: player)
            : SafeArea(
                child: Column(children: [
                  Align(
                    alignment: Alignment.centerLeft,
                    child: IconButton(tooltip: 'Close'.tr, onPressed: () => Get.back(), icon: Icon(Icons.close_rounded, color: appOnDark, size: 22.sp)),
                  ),
                  Expanded(child: Center(child: player)),
                ]),
              ),
      ),
    );
  }
}
