// Disalin dari web-hris/lib/helper/parse_helper.dart: ubah nilai JSON yang tipenya tidak konsisten.
String? asString(dynamic value) {
  return value?.toString();
}

int? asInt(dynamic value) {
  if (value == null) return null;

  if (value is int) {
    return value;
  }

  if (value is String) {
    return int.tryParse(value);
  }

  if (value is double) {
    return value.toInt();
  }

  if (value is num) {
    return value.toInt();
  }

  return null;
}

num? asNum(dynamic value) {
  if (value == null) return null;

  if (value is num) {
    return value;
  }

  if (value is String) {
    return num.tryParse(value);
  }

  return null;
}
