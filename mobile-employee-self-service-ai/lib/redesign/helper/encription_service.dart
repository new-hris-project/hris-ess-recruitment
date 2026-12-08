// Disalin dari lib/helper/encription_service.dart (aplikasi lama). Kunci harus sama dengan server.
import 'dart:typed_data';

import 'dart:math';
import 'dart:convert';

import 'package:encrypt/encrypt.dart';

final key = Key.fromUtf8('J87JUHYTG5623GHrhej789kjhyrRe34k'); //32 chars

// Generate a random IV
IV generateRandomIV() {
  final random = Random.secure();
  final iv =
      Uint8List.fromList(List<int>.generate(16, (_) => random.nextInt(256)));
  return IV(iv);
}

// Flutter encryption
String encryp(String text) {
  final iv = generateRandomIV(); // Generate a random IV
  final encrypter = Encrypter(AES(key, mode: AESMode.cbc));
  final encrypted = encrypter.encrypt(text, iv: iv);
  final ivBase64 = base64Encode(iv.bytes);
  return '${encrypted.base64}$ivBase64'; // Combine encrypted text and IV
}

// Flutter decryption
String decryp(String encryptedTextWithIV) {
  final encryptedBase64 = encryptedTextWithIV.substring(
      0, encryptedTextWithIV.length - 24); // Extract encrypted text base64
  final ivBase64 = encryptedTextWithIV
      .substring(encryptedTextWithIV.length - 24); // Extract IV base64

  final encrypted = Encrypted.fromBase64(encryptedBase64);
  final iv = IV(Uint8List.fromList(base64Decode(ivBase64)));

  final encrypter = Encrypter(AES(key, mode: AESMode.cbc));
  final decrypted = encrypter.decrypt(encrypted, iv: iv);
  return decrypted;
}
