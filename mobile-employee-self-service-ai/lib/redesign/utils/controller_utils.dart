import 'package:get/get.dart';

T findOrPutController<T extends GetxController>(T Function() create, {bool permanent = false}) {
  if (Get.isRegistered<T>()) {
    return Get.find<T>();
  } else {
    return Get.put(create(), permanent: permanent);
  }
}

void disposeAllControllers() {
  Get.deleteAll();
}
