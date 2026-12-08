import 'package:hive_flutter/hive_flutter.dart';
import 'package:mobile_employee_self_service/redesign/modules/auth/model/model_user.dart';
import 'package:mobile_employee_self_service/redesign/modules/informance/shared/controller/informance_store.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';

/// Buka box Hive redesign. Box user sama dengan aplikasi lama (lihat ModelUser).
/// Model baru: pakai typeId di luar 0 dan di luar 1–28 (dipakai Informance), misalnya mulai 100.
Future<void> openHive() async {
  await Hive.initFlutter();
  if (!Hive.isAdapterRegistered(0)) Hive.registerAdapter(ModelUserAdapter());
  if (!Hive.isBoxOpen(ModelUser.boxName)) await Hive.openBox<ModelUser>(ModelUser.boxName);
  // Data Informance (Face Card, IDP, Talent) disimpan sebagai JSON, tanpa adapter.
  await HiveInformanceKeyValue.open();
  // Notifikasi dan daftar libur (JSON, tanpa adapter), supaya tampil tanpa loading dan tanpa sinyal.
  await HiveNotificationKeyValue.open();
}
