import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_form.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_trip_form.dart';

const _plane = DinasTransportType(kode: 'AIRPLANE', nama: 'Airplane', isIntercity: true, locationType: 'AIRPORT');

const _types = DinasTypes(
  tripTypes: [DinasTripType(kode: 'DOM', nama: 'Domestic', isInternational: false)],
  routeTypes: [DinasRouteType(kode: 'ROUND', nama: 'Round trip', isRoundTrip: true, endDateEstimable: false, minLegs: 1, mustReturnToOrigin: true)],
  requestTypes: [
    DinasRequestType(kode: 'HOTEL', nama: 'Hotel', allowHotel: true, allowTicket: false),
    DinasRequestType(kode: 'TICKET', nama: 'Ticket', allowHotel: false, allowTicket: true),
    DinasRequestType(kode: 'BOTH', nama: 'Ticket & Hotel', allowHotel: true, allowTicket: true),
    DinasRequestType(kode: 'NONE', nama: 'No booking', allowHotel: false, allowTicket: false),
  ],
);

/// Form dengan transport dan hotel sudah terisi.
ControllerTripForm _filled() {
  final c = ControllerTripForm(TripFor.myself)
    ..types = _types
    ..transportType.value = _plane;
  c.purpose.text = 'Test trip';
  c.destinations.first
    ..from = const DinasOption(kode: 'JKT', nama: 'Jakarta')
    ..to = const DinasOption(kode: 'MDN', nama: 'Medan')
    ..depart = DateTime(2026, 11, 3)
    ..back = DateTime(2026, 11, 6);
  c.tickets.add(TripTicket(type: _plane)
    ..fromLocation = const DinasLocation(kode: 'CGK', nama: 'Soekarno-Hatta')
    ..toLocation = const DinasLocation(kode: 'KNO', nama: 'Kualanamu')
    ..departTime = const TimeOfDay(hour: 7, minute: 0)
    ..backTime = const TimeOfDay(hour: 17, minute: 0)
    ..passengers.add(c.traveller.name));
  c.stays.add(TripStay()
    ..hotel = const DinasOption(kode: 'H1', nama: 'Test Hotel')
    ..checkIn = DateTime(2026, 11, 3)
    ..checkOut = DateTime(2026, 11, 6)
    ..guests.add(c.traveller.name));
  return c;
}

Map<String, dynamic> _leg(Map<String, dynamic> body) => (body['destinations'] as List).first as Map<String, dynamic>;

void main() {
  test('both on: transport and hotel are sent', () {
    final b = _filled().buildBody();
    expect(b['kode_request_type'], 'BOTH');
    expect(_leg(b)['transports'], hasLength(1));
    expect(_leg(b)['hotels'], hasLength(1));
  });

  test('transport turned off after filling: only the hotel is sent', () {
    final c = _filled()..setInclude(transport: false);
    final b = c.buildBody();
    expect(b['kode_request_type'], 'HOTEL');
    expect(_leg(b)['transports'], isEmpty);
    expect(_leg(b)['hotels'], hasLength(1));
    expect(c.steps, ['Main', 'Hotel', 'Summary']);
  });

  test('hotel turned off after filling: only the transport is sent', () {
    final c = _filled()..setInclude(hotel: false);
    final b = c.buildBody();
    expect(b['kode_request_type'], 'TICKET');
    expect(_leg(b)['transports'], hasLength(1));
    expect(_leg(b)['hotels'], isEmpty);
    expect(c.steps, ['Main', 'Transport', 'Summary']);
  });

  test('both turned off after filling: neither is sent', () {
    final c = _filled()
      ..setInclude(transport: false)
      ..setInclude(hotel: false);
    final b = c.buildBody();
    expect(b['kode_request_type'], 'NONE');
    expect(_leg(b)['transports'], isEmpty);
    expect(_leg(b)['hotels'], isEmpty);
    expect(c.steps, ['Main', 'Summary']);
  });

  test('turned back on: the filled data returns', () {
    final c = _filled()
      ..setInclude(hotel: false)
      ..setInclude(hotel: true);
    expect(_leg(c.buildBody())['hotels'], hasLength(1));
  });

  test('hotel sends the room quantity, default 1, and no room type', () {
    final hotel = (_leg(_filled().buildBody())['hotels'] as List).first as Map<String, dynamic>;
    expect(hotel['jumlah_kamar'], 1);
    expect(hotel.containsKey('kode_room_type_requested'), isFalse);
  });

  test('hotel sends the chosen room quantity', () {
    final c = _filled();
    c.stays.first.rooms = 3;
    final hotel = (_leg(c.buildBody())['hotels'] as List).first as Map<String, dynamic>;
    expect(hotel['jumlah_kamar'], 3);
  });

  test('hotel row reads rooms, GL number and order date', () {
    final h = DinasHotelRow.fromJson({
      'id': 110,
      'nama_hotel': 'Test Hotel',
      'jumlah_kamar': 2,
      'tanggal_pesan': '2026-11-03',
      'no_gl': '12/FRL-OM/XI/2026',
      'rooms': [
        {'id': 2, 'kode_room_type': 'DLX', 'nama_room_type': 'Deluxe', 'smoking_room': 1, 'breakfast_included': 1},
        {'id': 3, 'kode_room_type': null, 'nama_room_type': null, 'smoking_room': 0, 'breakfast_included': null},
      ],
      'passengers': [],
    });
    expect(h.roomCount, 2);
    expect(h.glNumber, '12/FRL-OM/XI/2026');
    expect(h.orderDate, '2026-11-03');
    expect(h.rooms.first.type, 'Deluxe');
    expect(h.rooms.first.smoking, isTrue);
    expect(h.rooms.first.breakfastIncluded, isTrue);
    expect(h.rooms.last.type, isNull);
    expect(h.rooms.last.smoking, isFalse);
    expect(h.rooms.last.breakfastIncluded, isNull);
  });

  test('old hotel row without rooms still reads the old fields', () {
    final h = DinasHotelRow.fromJson({'id': 1, 'nama_hotel': 'Test Hotel', 'nama_room_type': 'Deluxe', 'breakfast_included': 0, 'passengers': []});
    expect(h.rooms, isEmpty);
    expect(h.roomCount, isNull);
    expect(h.room, 'Deluxe');
    expect(h.breakfastIncluded, isFalse);
  });
}
