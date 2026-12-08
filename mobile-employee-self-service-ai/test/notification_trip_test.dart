import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/controller/controller_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/model/model_notification.dart';
import 'package:mobile_employee_self_service/redesign/modules/notification/services/service_notification.dart';

Map<String, dynamic> _event({int id = 31, String kind = 'booked', bool read = false, String at = '2026-11-06 09:15:00'}) => {
      'id': id,
      'kind': kind,
      'id_dinas': 'DNS/2026/11/00001',
      'route': 'Surabaya - Jakarta - Surabaya',
      'change': 'A booking is ready',
      'next_action': 'Confirm or reject the offer',
      'created_at': at,
      'read': read,
    };

class _Source implements NotificationSource {
  _Source({this.inbox = const [], this.trips = const [], this.online = true});

  List<Map<String, dynamic>> inbox;
  List<Map<String, dynamic>>? trips;
  bool online;
  final read = <String>[];
  var readAll = 0;

  @override
  Future<NotificationSnapshot> fetch() async => NotificationSnapshot(inbox: inbox, tripInbox: trips);

  @override
  Future<bool> markRead(String id) async {
    if (online) read.add(id);
    return online;
  }

  @override
  Future<bool> markAllRead() async {
    readAll++;
    return online;
  }

  @override
  Future<bool> delete(String id) async => online;
}

ControllerNotification _controller(_Source source, {DateTime? now}) {
  final c = ControllerNotification(kv: MemoryNotificationKeyValue(), source: source, clock: () => now ?? DateTime(2026, 11, 6, 12));
  c.onInit();
  return c;
}

void main() {
  group('a trip event', () {
    test('shows the server text and opens the trip', () {
      final n = ModelNotification.tryParseTrip(_event())!;
      expect(n.id, 'dinas:31');
      expect(n.title, 'A booking is ready');
      expect(n.subtitle, 'DNS/2026/11/00001 · Surabaya - Jakarta - Surabaya');
      expect(n.description, 'Confirm or reject the offer');
      expect(n.context, ModelNotification.trip);
      expect(n.contextId, 'DNS/2026/11/00001');
      expect(n.read, isFalse);
      expect(n.canDelete, isFalse);
    });

    test('an unknown kind still shows as a plain row', () {
      final n = ModelNotification.tryParseTrip(_event(kind: 'something_new'))!;
      expect(n.title, 'A booking is ready');
      expect(n.contextId, isNotNull);
    });

    test('a row without text or a trip stays usable', () {
      final n = ModelNotification.tryParseTrip({'id': 5, 'created_at': '2026-11-06 09:15:00', 'id_dinas': null, 'route': null, 'change': '', 'next_action': null})!;
      expect(n.title, 'Business trip update');
      expect(n.subtitle, '');
      expect(n.contextId, isNull);
    });

    test('a broken row is skipped', () {
      expect(ModelNotification.tryParseTrip({'created_at': '2026-11-06 09:15:00'}), isNull);
      expect(ModelNotification.tryParseTrip({'id': 5}), isNull);
    });

    test('its id is sent back as a number', () {
      expect(ModelNotification.tripEventId('dinas:31'), 31);
      expect(ModelNotification.tripEventId('31'), isNull);
      expect(ApiNotificationSource.tripReadBody(31), {
        'ids': [31],
      });
    });

    test('a normal notification can still be deleted', () {
      final n = ModelNotification.tryParse({'id': '31', 'created_at': '2026-11-06T09:15:00', 'title': 'Leave approved'})!;
      expect(n.canDelete, isTrue);
    });
  });

  group('the list', () {
    final normal = {'id': '31', 'created_at': '2026-11-06T08:00:00', 'title': 'Leave approved'};

    test('holds both kinds, newest first, even with the same id', () async {
      final c = _controller(_Source(inbox: [normal], trips: [_event()]));
      await c.sync();
      expect(c.items.map((n) => n.id), ['dinas:31', '31']);
      expect(c.unread, 2);
    });

    test('keeps the old trip events when the trip inbox can not be reached', () async {
      final source = _Source(trips: [_event()]);
      final c = _controller(source);
      await c.sync();
      source.trips = null;
      await c.sync();
      expect(c.items.map((n) => n.id), ['dinas:31']);
    });

    test('marks only the trip event read', () async {
      final source = _Source(inbox: [normal], trips: [_event()]);
      final c = _controller(source);
      await c.sync();
      await c.markRead(c.items.first);
      expect(source.read, ['dinas:31']);
      expect(c.items.first.read, isTrue);
      expect(c.items.last.read, isFalse);
    });

    test('a read made offline survives the next sync and is sent again', () async {
      final source = _Source(trips: [_event()], online: false);
      final c = _controller(source);
      await c.sync();
      await c.markRead(c.items.first);
      await c.sync();
      expect(c.items.first.read, isTrue);
      source.online = true;
      await c.sync();
      expect(source.read, ['dinas:31']);
    });

    test('mark all read covers trip events', () async {
      final source = _Source(inbox: [normal], trips: [_event()]);
      final c = _controller(source);
      await c.sync();
      expect(await c.markAllRead(), 2);
      expect(source.readAll, 1);
      expect(c.unread, 0);
    });

    test('a read event clears 7 days after it was read here', () async {
      final source = _Source(trips: [_event()]);
      var now = DateTime(2026, 11, 6, 12);
      final kv = MemoryNotificationKeyValue();
      final c = ControllerNotification(kv: kv, source: source, clock: () => now);
      c.onInit();
      await c.sync();
      await c.markRead(c.items.first);
      source.trips = [_event(read: true)];
      await c.sync();
      expect(c.items, hasLength(1));
      now = now.add(ControllerNotification.keepRead + const Duration(hours: 1));
      await c.sync();
      expect(c.items, isEmpty);
    });

    test('an event already read elsewhere clears 7 days after it happened', () async {
      final c = _controller(_Source(trips: [_event(read: true, at: '2026-10-20 09:15:00')]));
      await c.sync();
      expect(c.items, isEmpty);
    });
  });
}
