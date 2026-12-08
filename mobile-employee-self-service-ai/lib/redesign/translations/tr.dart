import 'package:get/get.dart';

extension TrWith on String {
  /// `.tr` dengan isian `@nama`. Pengganti `trParams` GetX, yang mengganti sesuai urutan map
  /// sehingga `@value` ikut merusak `@value2`. Di sini nama terpanjang diganti lebih dulu.
  String trWith(Map<String, String> args) {
    var text = tr;
    final names = args.keys.toList()..sort((a, b) => b.length.compareTo(a.length));
    for (final name in names) {
      text = text.replaceAll('@$name', args[name]!);
    }
    return text;
  }
}
