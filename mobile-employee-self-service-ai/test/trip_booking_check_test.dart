import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/controller/controller_trip_dinas_detail.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/model/model_dinas.dart';
import 'package:mobile_employee_self_service/redesign/modules/trip/widgets/trip_reject_booking_form.dart';

Map<String, dynamic> _transport({int id = 1, bool canConfirm = true, Object? round = 45, Object? version = 2, String status = 'Booked', String? confirmation = 'pending', Object? canceledAt}) => {
      'id': id,
      'nama_transport_type': 'Airplane',
      'nama_operator': 'Garuda Indonesia',
      'origin_text': 'CGK',
      'destination_text': 'KNO',
      'departure_at': '2026-11-20 07:00:00',
      'status': status,
      'id_current_booking_round': round,
      'offer_version': version,
      'confirmation_status': confirmation,
      'canceled_at': canceledAt,
      'capabilities': {'can_confirm': canConfirm},
    };

Map<String, dynamic> _hotel({bool canConfirm = true}) => {
      'id': 9,
      'nama_hotel': 'Aston Medan',
      'check_in': '2026-11-20',
      'check_out': '2026-11-23',
      'status': 'Booked',
      'id_current_booking_round': 46,
      'offer_version': 1,
      'confirmation_status': 'pending',
      'capabilities': {'can_confirm': canConfirm},
    };

DinasDetail _trip({List<Map<String, dynamic>> transports = const [], List<Map<String, dynamic>> hotels = const [], Map<String, dynamic> extra = const {}}) => DinasDetail.fromJson({
      'id': 'DNS/2026/11/00001',
      'status': 'Approved',
      'purpose': 'Audit',
      'revision': 3,
      'destinations': [
        {'id': 1, 'seq': 1, 'nama_origin_city': 'Jakarta', 'nama_destination_city': 'Medan', 'transports': transports, 'hotels': hotels},
      ],
      ...extra,
    });

void main() {
  group('bookings to check', () {
    test('lists transport and hotel the server lets this user confirm', () {
      final list = _trip(transports: [_transport()], hotels: [_hotel()]).bookingsToCheck;
      expect(list.map((b) => b.isHotel), [false, true]);
      // Kota leg, bukan kode bandara: setelah OM memesan, from/to baris bisa kosong (QA E26, 11-12-2026).
      expect(list.first.name, 'Garuda Indonesia · Jakarta → Medan');
      expect(list.first.idRound, 45);
      expect(list.first.offerVersion, 2);
      expect(list.last.id, 9);
    });

    test('follows can_confirm, never the status alone', () {
      expect(_trip(transports: [_transport(canConfirm: false)]).bookingsToCheck, isEmpty);
    });

    test('skips a canceled row', () {
      expect(_trip(transports: [_transport(canceledAt: '2026-11-01 10:00:00')]).bookingsToCheck, isEmpty);
    });

    test('skips a row without a round or offer version, because the server would refuse it', () {
      expect(_trip(transports: [_transport(round: null)]).bookingsToCheck, isEmpty);
      expect(_trip(transports: [_transport(version: null)]).bookingsToCheck, isEmpty);
    });
  });

  test('booking label shows only on a booked row', () {
    expect(bookingConfirmationLabel('Book', 'pending'), 'Waiting acceptance');
    expect(bookingConfirmationLabel('Book', 'confirmed'), 'Accepted');
    expect(bookingConfirmationLabel('Book', 'needs_offer'), contains('new offer'));
    expect(bookingConfirmationLabel('Reschedule', 'pending'), isNull);
    expect(bookingConfirmationLabel('Booked', 'pending'), 'Waiting acceptance');
    expect(bookingConfirmationLabel('Booked', 'confirmed'), 'Accepted');
    expect(bookingConfirmationLabel('Booked', 'rejected'), contains('books it again'));
    expect(bookingConfirmationLabel('Booked', 'legacy_exempt'), isNull);
    expect(bookingConfirmationLabel('Issued', 'confirmed'), isNull);
  });

  group('booked row state', () {
    DinasTransportRow row(Map<String, dynamic> extra) => DinasTransportRow.fromJson({..._transport(status: 'Book'), ...extra});

    test('a pending change is read from the row', () {
      expect(row({}).changePending, isFalse);
      expect(row({'pending_change': {'id': 3}}).changePending, isTrue);
    });

    test('no reschedule when the server sends none', () {
      expect(row({'after_issue_request': null}).reschedule, isNull);
    });

    test('a reschedule offer brings its new dates and file', () {
      final x = row({
        'status': 'Reschedule',
        'booking_file_path': 'old.pdf',
        'after_issue_request': {
          'status': 'waiting_confirmation',
          'new_dates': {'departure_at': '2026-12-01 08:00:00', 'return_at': '2026-12-03 08:00:00'},
          'offer': {'booking_file_path': 'new.pdf'},
        },
      });
      expect(x.reschedule!.departureAt, '2026-12-01 08:00:00');
      expect(x.reschedule!.returnAt, '2026-12-03 08:00:00');
      expect(x.reschedule!.label, contains('your answer'));
      // Yang diperiksa requester harus file baru, bukan booking lama.
      expect(DinasBookingCheck.transport(x).bookingFile, 'new.pdf');
    });

    test('before OM books, the check keeps the current file', () {
      final x = row({'booking_file_path': 'old.pdf', 'after_issue_request': {'status': 'waiting_om', 'new_dates': {'departure_at': '2026-12-01 08:00:00'}, 'offer': null}});
      expect(x.reschedule!.bookingFile, isNull);
      expect(DinasBookingCheck.transport(x).bookingFile, 'old.pdf');
    });

    test('an unknown reschedule status still reads as in progress', () {
      expect(const DinasReschedule(status: 'new_state').label, 'Reschedule is in progress.');
    });
  });

  group('reject reason', () {
    test('Wrong hotel is offered on a hotel only', () {
      expect(tripRejectChoices(hotel: true), contains('Wrong hotel'));
      expect(tripRejectChoices(hotel: false), isNot(contains('Wrong hotel')));
    });

    test('a choice is required', () => expect(tripRejectReason(null, 'Too early'), isNull));

    test('Other needs a note', () {
      expect(tripRejectReason(tripRejectOther, '   '), isNull);
      expect(tripRejectReason(tripRejectOther, ' Flight is full '), 'Flight is full');
    });

    test('a note is added to the choice', () {
      expect(tripRejectReason('Wrong time', ''), 'Wrong time');
      expect(tripRejectReason('Wrong time', 'Need the morning flight'), 'Wrong time: Need the morning flight');
    });
  });

  group('cancel', () {
    test('reads the pending state', () {
      expect(_trip().cancellationPending, isFalse);
      expect(_trip(extra: {'cancellation_pending': true}).cancellationPending, isTrue);
    });

    test('reads the reason only from a rejected cancellation', () {
      expect(_trip().cancellationRejectedReason, isNull);
      expect(_trip(extra: {'cancellation': {'status': 'pending'}}).cancellationRejectedReason, isNull);
      expect(_trip(extra: {'cancellation': {'status': 'rejected', 'decided_reason': 'Trip still needed'}}).cancellationRejectedReason, 'Trip still needed');
    });

    test('reads the stage after the manager approved', () {
      Map<String, dynamic> extra(bool pending, String status) => {'cancellation_pending': pending, 'cancellation': {'status': status}};
      expect(_trip(extra: extra(true, 'pending')).cancellationWithOm, isFalse);
      expect(_trip(extra: extra(true, 'approved')).cancellationWithOm, isTrue);
      expect(_trip(extra: extra(false, 'approved')).cancellationWithOm, isFalse);
      expect(_trip(extra: extra(false, 'om_denied')).cancellationNotAvailable, isTrue);
      expect(_trip(extra: extra(false, 'om_denied')).cancellationRejectedReason, isNull);
    });

    test('shows the reason Office Management gave, not the manager note', () {
      final denied = _trip(extra: {
        'cancellation': {'status': 'om_denied', 'decided_reason': 'Fine by me', 'om_denied_reason': 'The agent refused'},
      });
      expect(tripNotAvailableNote(denied), contains('with the agent: The agent refused.'));
      expect(tripNotAvailableNote(denied), isNot(contains('Fine by me')));
    });

    test('still reads well when Office Management gave no reason', () {
      final denied = _trip(extra: {'cancellation': {'status': 'om_denied'}});
      expect(tripNotAvailableNote(denied), contains('with the agent. The trip stays open'));
    });

    test('the warning names the superior on every trip', () {
      expect(tripCancelNote(_trip()), contains('Your superior approves first'));
      expect(tripCancelNote(_trip(extra: {'employee_travels': 0})), contains('Your superior approves first'));
      expect(tripCancelNote(_trip(extra: {'employee_travels': 0})), contains('all its transport and hotels'));
    });
  });
}
