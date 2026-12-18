import 'package:get/get.dart';
import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:mobile_employee_self_service/redesign/helper/client_api.dart';
import 'package:mobile_employee_self_service/redesign/helper/session.dart';
import 'package:mobile_employee_self_service/redesign/modules/mobil_pool/screen/screen_mobil_pool.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/model/model_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/ptk/screen/screen_screening_review.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/screen/screen_notification.dart';

/// Push notification (FCM): token HP dikirim ke api-ess supaya server bisa mengirim notifikasi ke login ini.
/// POST /notification/device setelah login (dan saat token diganti Firebase), DELETE saat log out.
/// Semua di belakang layar: gagal tidak menampilkan toast dan tidak menghalangi login/log out.
///
/// Tampilan: saat app di background/tertutup, Android menampilkan notifikasi sendiri (channel [_channel], diset di
/// AndroidManifest). Saat app terbuka, FCM tidak menampilkan apa-apa, jadi [_showForeground] yang menampilkannya.
class ServicePush {
  ServicePush._();

  static bool _ready = false;
  static StreamSubscription<String>? _refreshSub;
  static StreamSubscription<RemoteMessage>? _messageSub;
  static StreamSubscription<RemoteMessage>? _openedSub;
  static AppLifecycleListener? _lifecycle;

  /// Push yang diketuk sebelum Home terbuka (app tadinya tertutup). Dibuka oleh [openPending].
  static Map<String, dynamic>? _pending;
  static bool _homeOpen = false;
  static final _json = Options(contentType: 'application/json');

  static const bool _pushEnabled = bool.fromEnvironment('ESS_PUSH', defaultValue: true);

  static final _local = FlutterLocalNotificationsPlugin();
  static const _channel = AndroidNotificationChannel(
    'ess_default',
    'Notifications',
    description: 'Approvals, request status and announcements',
    importance: Importance.high,
  );

  /// Dipanggil sekali di initRedesign. iOS belum punya GoogleService-Info.plist, jadi gagal di sana = push mati saja.
  static Future<void> init() async {
    // --dart-define=ESS_PUSH=false: Firebase tidak dijalankan (tidak ada koneksi ke server Google), langkah push hanya dicatat di log.
    if (!_pushEnabled) {
      debugPrint('Push off (ESS_PUSH=false): Firebase not started');
      return;
    }
    try {
      await Firebase.initializeApp();
      _ready = true;
      await _initLocal();
      _refreshSub ??= FirebaseMessaging.instance.onTokenRefresh.listen((token) async {
        if (await Session.isLoggedIn()) await _save(token);
      });
      _messageSub ??= FirebaseMessaging.onMessage.listen((m) {
        _showForeground(m);
        _refreshInbox();
      });
      _openedSub ??= FirebaseMessaging.onMessageOpenedApp.listen((m) {
        _refreshInbox();
        _openFromPush(m.data);
      });
      // App tadinya tertutup dan dijalankan dari push, baik push FCM maupun notifikasi lokal dari _showForeground.
      final initial = await FirebaseMessaging.instance.getInitialMessage();
      final launch = await _local.getNotificationAppLaunchDetails();
      _pending = initial?.data ?? (launch?.didNotificationLaunchApp == true ? pushPayload(launch?.notificationResponse?.payload) : null);
    } catch (e) {
      debugPrint('Firebase init failed: $e');
    }
  }

  /// Inbox (layar Notifications dan badge lonceng) diperbarui saat app kembali dibuka dari background.
  /// Dipasang terpisah dari Firebase, jadi tetap jalan walaupun push mati (iOS belum punya plist).
  static void listenLifecycle() {
    _lifecycle ??= AppLifecycleListener(onResume: _refreshInbox);
  }

  /// Dipanggil ScreenMain saat Home terbuka: buka push yang diketuk sewaktu app masih tertutup.
  static void openPending() {
    _homeOpen = true;
    final data = _pending;
    _pending = null;
    if (data != null) _openFromPush(data);
  }

  /// Id trip dari push business trip. Id trip berupa teks, misalnya DNS/2026/10/00031.
  static String? tripIdOf(Map<String, dynamic> data) {
    final id = '${data['context_id'] ?? ''}'.trim();
    return data['context'] == ModelNotification.trip && id.isNotEmpty ? id : null;
  }

  /// Id persetujuan dari push kandidat yang menunggu keputusan user PTK.
  static int? screeningReviewIdOf(Map<String, dynamic> data) =>
      data['context'] == 'screening_review' ? int.tryParse('${data['context_id'] ?? ''}') : null;

  /// Data push dari payload notifikasi lokal. Null bila payload kosong atau rusak.
  static Map<String, dynamic>? pushPayload(String? payload) {
    if (payload == null || payload.isEmpty) return null;
    try {
      final data = json.decode(payload);
      return data is Map ? data.cast<String, dynamic>() : null;
    } on FormatException {
      return null;
    }
  }

  /// Push yang diketuk: buka trip atau kandidat yang dimaksud. Server mengecek akses lagi saat halamannya dimuat.
  static Future<void> _openFromPush(Map<String, dynamic> data) async {
    if (!_homeOpen) {
      _pending = data;
      return;
    }
    if (!await Session.isLoggedIn()) return;
    final trip = tripIdOf(data), review = screeningReviewIdOf(data);
    if (trip != null) {
      await openTripEvent(trip);
    } else if (review != null) {
      openScreeningReview(review);
    } else if (data['context'] == 'mobil_pool') {
      Get.to(() => ScreenMobilPool(), preventDuplicates: false);
    }
  }

  /// Notifikasi lokal dari [_showForeground] diketuk.
  static void _onLocalTap(NotificationResponse response) {
    final data = pushPayload(response.payload);
    if (data != null) _openFromPush(data);
  }

  /// Ambil ulang inbox kalau sedang login (push masuk, app dibuka lagi).
  static Future<void> _refreshInbox() async {
    if (await Session.isLoggedIn()) unawaited(ControllerNotification.to.sync());
  }

  static Future<void> _initLocal() async {
    await _local.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings('@mipmap/ic_launcher'),
        iOS: DarwinInitializationSettings(requestAlertPermission: false, requestBadgePermission: false, requestSoundPermission: false),
      ),
      onDidReceiveNotificationResponse: _onLocalTap,
    );
    await _local.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()?.createNotificationChannel(_channel);
    // iOS menampilkan sendiri saat app terbuka (tidak lewat local notification).
    await FirebaseMessaging.instance.setForegroundNotificationPresentationOptions(alert: true, badge: true, sound: true);
  }

  /// Pesan yang masuk saat app terbuka. Hanya Android; iOS sudah lewat setForegroundNotificationPresentationOptions.
  static Future<void> _showForeground(RemoteMessage message) async {
    debugPrint('FCM message (foreground): ${message.notification?.title} ${message.data}');
    final n = message.notification;
    if (n == null || !Platform.isAndroid) return;
    await _local.show(
      id: message.messageId?.hashCode ?? DateTime.now().millisecondsSinceEpoch ~/ 1000,
      title: n.title,
      body: n.body,
      payload: json.encode(message.data),
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          _channel.id,
          _channel.name,
          channelDescription: _channel.description,
          importance: Importance.high,
          priority: Priority.high,
          styleInformation: BigTextStyleInformation(n.body ?? ''),
        ),
      ),
    );
  }

  /// Minta izin notifikasi, ambil fcm_token, lalu POST /notification/device. Dipanggil setelah login dan saat app dibuka dalam keadaan login.
  static Future<void> registerDevice() async {
    if (!_pushEnabled) {
      debugPrint('Push off (ESS_PUSH=false): device not registered for push');
      return;
    }
    if (!_ready) return;
    try {
      final messaging = FirebaseMessaging.instance;
      final permission = await messaging.requestPermission();
      debugPrint('FCM permission: ${permission.authorizationStatus}');
      final token = await messaging.getToken();
      if (token != null && token.isNotEmpty) await _save(token);
    } catch (e) {
      debugPrint('FCM register failed: $e');
    }
  }

  /// DELETE /notification/device. Harus dipanggil sebelum token login dihapus dari HP.
  static Future<void> unregisterDevice() async {
    if (!_ready) return;
    try {
      await ClientApi().dio.delete('/notification/device', options: _json).timeout(const Duration(seconds: 5));
    } catch (e) {
      debugPrint('FCM unregister failed: $e');
    }
  }

  static Future<void> _save(String token) async {
    try {
      debugPrint('FCM token: $token');
      final res = await ClientApi().dio.post(
            '/notification/device',
            data: json.encode({'fcm_token': token, 'platform': Platform.isIOS ? 'ios' : 'android'}),
            options: _json,
          );
      debugPrint('FCM save device response: ${res.statusCode} ${res.data}');
    } on DioException catch (e) {
      debugPrint('FCM save device failed: ${e.response?.statusCode} ${e.response?.data ?? e.message}');
    } catch (e) {
      debugPrint('FCM save device failed: $e');
    }
  }
}
