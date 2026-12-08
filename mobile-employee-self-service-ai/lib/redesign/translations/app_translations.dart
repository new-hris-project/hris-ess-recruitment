import 'package:get/get.dart';
import 'package:mobile_employee_self_service/redesign/translations/id.dart';

/// Teks layar. Kuncinya teks Inggris di kode (`'Leave'.tr`), jadi bahasa Inggris tidak perlu peta:
/// kunci yang tidak ada di peta tampil apa adanya. Bahasa Indonesia ada di `id.dart`.
class AppTranslations extends Translations {
  @override
  Map<String, Map<String, String>> get keys => {'en': const {}, 'id': id};
}
