import 'package:flutter/material.dart';

// ===========================================================================
// REDESIGN PALETTE — warna dari canvas ESS Redesign (FIX Page Reference).
// Pakai konstanta ini, jangan menulis Color(0x...) baru di screen atau widget.
// Kalau butuh warna baru, tambahkan di sini dulu dengan nama dan kegunaannya.
// ===========================================================================

// Ink / teks
const appInk = Color(0xFF0A0F2C); // teks utama, tombol utama, tab aktif
const appInkSoft = Color(0xFF334155); // teks isi
const appTextBody = Color(0xFF475569); // isi dialog
const appTextMuted = Color(0xFF64748B); // label, caption
const appTextFaint = Color(0xFF94A3B8); // chevron, placeholder

// Permukaan & garis
const appWhite = Color(0xFFFFFFFF);
const appSurfaceSoft = Color(0xFFF8FAFC); // kotak isi dalam card
const appSurfaceMuted = Color(0xFFF1F5F9); // ikon tile, segmented, divider tipis
const appLine = Color(0xFFE2E8F0); // border card, input, garis baris
const appLineStrong = Color(0xFFCBD5E1); // grab handle, placeholder gambar

// Aksen biru
const appBlue = Color(0xFF1D4ED8); // link, aksen, badge info
const appBlueBright = Color(0xFF2563EB); // grafik, avatar
const appBlueSoft = Color(0xFFEFF6FF); // latar badge/ikon biru
const appBlueLight = Color(0xFFDBEAFE); // avatar inisial
const appBlueDeep = Color(0xFF1E3A8A); // teks inisial avatar
const appBlueBorder = Color(0xFFBFDBFE); // garis kotak Insight / Announcement

// Status
const appDanger = Color(0xFFB91C1C);
const appDangerSoft = Color(0xFFFEF2F2);
const appDangerBorder = Color(0xFFFECACA);
const appDangerBright = Color(0xFFDC2626); // badge angka merah di nav
const appWarning = Color(0xFFB45309);
const appWarningSoft = Color(0xFFFFFBEB);
const appWarningBorder = Color(0xFFFDE68A); // garis kotak "In development" dan latar badge-nya
const appWarningDeep = Color(0xFF92400E); // judul/teks badge "In development"
const appWarningInk = Color(0xFF78350F); // isi kotak "In development"
const appSuccess = Color(0xFF15803D);
const appSuccessSoft = Color(0xFFF0FDF4);
// Warna ikon layanan (All services)
const appGreen = Color(0xFF047857);
const appGreenSoft = Color(0xFFECFDF5);
const appSky = Color(0xFF0369A1);
const appSkySoft = Color(0xFFF0F9FF);
const appOrange = Color(0xFFC2410C);
const appOrangeSoft = Color(0xFFFFF7ED);
const appTeal = Color(0xFF0F766E);
const appTealSoft = Color(0xFFF0FDFA);
const appPurple = Color(0xFF6D28D9);
const appPurpleSoft = Color(0xFFF5F3FF);

// Home: grafik kehadiran, kotak angka, tile cepat
const appChartPresent = appBlue;
const appChartLeave = Color(0xFF60A5FA);
const appChartOnTime = Color(0xFF16A34A); // titik "On time" di kalender kehadiran
const appChartLate = Color(0xFFF59E0B);
const appChartAbsent = appDangerBright;
const appChartTrip = Color(0xFF7C3AED); // MSS · Team attendance: Trip
const appSurfaceStat = Color(0xFFF4F5F7); // kotak angka kecil, tombol bulat abu
const appSuccessChip = Color(0xFFDCFCE7); // chip "Very good"
const appTileSurface = Color(0xF0FFFFFF); // tile LEAVE/TRIP/CLAIM/MORE di header (94%)
const appNotifDot = Color(0xFFF87171); // titik merah notifikasi di header

// Snackbar & overlay
const appToastSurface = Color(0xFF0F172A);
const appToastSuccess = Color(0xFF4ADE80);
const appToastWarning = Color(0xFFFCD34D);
const appToastError = Color(0xFFFCA5A5);
const appToastInfo = Color(0xFF93C5FD);
const appScrim = Color(0x8C04061A); // rgba(4,6,26,.55)
const appShadowDialog = Color(0x5904061A); // bayangan dialog tengah
const appShadowSheet = Color(0x4D04061A); // bayangan bottom sheet
const appShadowNav = Color(0x1A0A0F2C); // bayangan bottom nav

// Header gradient (navy). Dipakai semua header screen.
// Canvas: radial-gradient(140% 110% at 90% 100%, ...). CSS memakai elips selebar 140% kotak dan setinggi 110%;
// RadialGradient Flutter selalu lingkaran, jadi CssEllipse meregangkannya menjadi elips yang sama.
const appHeaderGradient = RadialGradient(
  center: Alignment(0.8, 1.0),
  radius: 1.0,
  transform: CssEllipse(at: Offset(0.9, 1.0), size: Size(1.4, 1.1)),
  colors: [
    Color(0xFF4F8DF5),
    Color(0xFF1E3A8A),
    Color(0xFF0B1240),
    Color(0xFF04061A),
  ],
  stops: [0.0, 0.35, 0.65, 1.0],
);

// Versi lebih terang (canvas: radial-gradient(140% 90% at 85% 100%, ...)). Dipakai tab utama, form,
// detail dengan angka besar, Face Card, IDP dan Talent; sama dengan board canvas yang memakai #B9DCFF.
const appHeaderGradientBright = RadialGradient(
  center: Alignment(0.7, 1.0),
  radius: 1.0,
  transform: CssEllipse(at: Offset(0.85, 1.0), size: Size(1.4, 0.9)),
  colors: [
    Color(0xFFB9DCFF),
    Color(0xFF4F8DF5),
    Color(0xFF1E3A8A),
    Color(0xFF0B1240),
    Color(0xFF04061A),
  ],
  stops: [0.0, 0.22, 0.48, 0.72, 1.0],
);

// Tab utama Home · My Task · MSS (canvas: radial-gradient(140% 75% at 85% 100%, ...)).
const appHeaderGradientTab = RadialGradient(
  center: Alignment(0.7, 1.0),
  radius: 1.0,
  transform: CssEllipse(at: Offset(0.85, 1.0), size: Size(1.4, 0.75)),
  colors: [
    Color(0xFFB9DCFF),
    Color(0xFF4F8DF5),
    Color(0xFF1E3A8A),
    Color(0xFF0B1240),
    Color(0xFF04061A),
  ],
  stops: [0.0, 0.2, 0.45, 0.7, 1.0],
);

// Login (canvas: radial-gradient(120% 90% at 85% 100%, ...)).
const appHeaderGradientLogin = RadialGradient(
  center: Alignment(0.7, 1.0),
  radius: 1.0,
  transform: CssEllipse(at: Offset(0.85, 1.0), size: Size(1.2, 0.9)),
  colors: [
    Color(0xFFB9DCFF),
    Color(0xFF4F8DF5),
    Color(0xFF1E3A8A),
    Color(0xFF0B1240),
    Color(0xFF04061A),
  ],
  stops: [0.0, 0.22, 0.5, 0.75, 1.0],
);

// Splash, layar penuh (canvas: radial-gradient(120% 70% at 80% 100%, ...)).
const appHeaderGradientSplash = RadialGradient(
  center: Alignment(0.6, 1.0),
  radius: 1.0,
  transform: CssEllipse(at: Offset(0.8, 1.0), size: Size(1.2, 0.7)),
  colors: [
    Color(0xFFB9DCFF),
    Color(0xFF4F8DF5),
    Color(0xFF1E3A8A),
    Color(0xFF0B1240),
    Color(0xFF04061A),
  ],
  stops: [0.0, 0.22, 0.5, 0.75, 1.0],
);

/// Elips gradient seperti CSS `radial-gradient(<w>% <h>% at <x>% <y>%)`.
/// Pakai bersama RadialGradient(radius: 1.0, center: titik yang sama dengan [at]).
class CssEllipse extends GradientTransform {
  const CssEllipse({required this.at, required this.size});

  /// Titik pusat sebagai pecahan kotak (0.9, 1.0) = 90% dari kiri, di tepi bawah.
  final Offset at;

  /// Jari-jari elips sebagai pecahan lebar dan tinggi kotak (1.4, 1.1) = 140% × 110%.
  final Size size;

  @override
  Matrix4 transform(Rect bounds, {TextDirection? textDirection}) {
    final cx = bounds.left + bounds.width * at.dx, cy = bounds.top + bounds.height * at.dy;
    final r = bounds.shortestSide; // lingkaran RadialGradient dengan radius 1.0
    return Matrix4.translationValues(cx, cy, 0)
      ..multiply(Matrix4.diagonal3Values(size.width * bounds.width / r, size.height * bounds.height / r, 1))
      ..multiply(Matrix4.translationValues(-cx, -cy, 0));
  }
}

// Teks di atas header gelap
const appOnDark = Color(0xFFFFFFFF);
const appOnDarkMuted = Color(0xCCFFFFFF); // 80%
const appOnDarkFaint = Color(0xB3FFFFFF); // 70%
const appOnDarkLine = Color(0x2EFFFFFF); // border chip di header
const appOnDarkFill = Color(0x0FFFFFFF); // isi chip di header
const appOnDarkCard = Color(0x14FFFFFF); // kartu tembus di header (8%)
const appOnDarkCardLine = Color(0x24FFFFFF); // garis kartu tembus (14%)

// Radius & jarak (px sebelum .sp)
const double radiusCard = 16;
const double radiusSheet = 24;
const double radiusPill = 999;
const double gutter = 16;
