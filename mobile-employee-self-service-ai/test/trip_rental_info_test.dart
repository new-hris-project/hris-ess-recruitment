import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';

void main() {
  test('the car and driver of an issued rental car follow the order of the OM form', () {
    final p = DinasRowPassenger.fromJson({
      'nama': 'ANISA', 'rental_tipe_mobil': 'Zenix', 'rental_plat_nomor': 'B 1123 JKS', 'rental_nama_driver': 'Yanto',
      'rental_hp_driver': '0811', 'rental_email': 'trac@email.com', 'rental_catatan': ' ', 'harga_tambahan': 75000,
    }, 'nomor_tiket');
    expect(p.rental!.rows, [('Car type', 'Zenix'), ('Car plate no.', 'B 1123 JKS'), ('Driver', 'Yanto'), ('Driver phone', '0811'), ('Rental email', 'trac@email.com')]);
    expect(p.rental!.additionalPrice, 75000);
  });

  test('one car for everyone is shown once; another car or a passenger not issued yet is shown per passenger', () {
    DinasRowPassenger p(String? car) => DinasRowPassenger.fromJson({'nama': 'A', 'rental_tipe_mobil': car}, 'nomor_tiket');
    expect(DinasRentalInfo.sameFor([p('Zenix'), p('Zenix')]), isTrue);
    expect(DinasRentalInfo.sameFor([p('Zenix'), p('Avanza')]), isFalse);
    expect(DinasRentalInfo.sameFor([p('Zenix'), p(null)]), isFalse);
    expect(DinasRentalInfo.sameFor([p(null)]), isFalse);
    expect(DinasRentalInfo.sameFor([]), isFalse);
  });

  test('a flight, a rental not issued yet and an older server have no rental info', () {
    expect(DinasRowPassenger.fromJson({'nama': 'ANISA', 'nomor_tiket': 'GA-1'}, 'nomor_tiket').rental, isNull);
    expect(DinasRowPassenger.fromJson({'nama': 'ANISA', 'rental_tipe_mobil': null, 'harga_tambahan': null}, 'nomor_tiket').rental, isNull);
  });
}
