import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'package:mywap_mobile/core/constants/app_env.dart';
import 'package:mywap_mobile/features/auth/application/auth_controller.dart';
import 'package:mywap_mobile/features/auth/data/models/user.dart';
import 'package:mywap_mobile/features/events/application/event_providers.dart';
import 'package:mywap_mobile/features/events/data/event_repository.dart';
import 'package:mywap_mobile/features/events/data/models/event.dart';
import 'package:mywap_mobile/features/scan/application/attendance_web_check_in.dart';
import 'package:mywap_mobile/features/scan/presentation/attendance_check_in_screen.dart';
import 'package:mywap_mobile/shared/l10n/app_localizations.dart';

class _GuestAuthController extends AuthController {
  @override
  AuthState build() => const AuthUnauthenticated();
}

class _RestoringAuthController extends AuthController {
  @override
  AuthState build() => const AuthLoading();

  void resolve(AuthState value) => state = value;
}

class _CheckInRepository implements EventRepository {
  final checkIns = <({int id, String token})>[];

  @override
  Future<EventDetail> detail(int id) async => const EventDetail();

  @override
  Future<Map<String, dynamic>> checkIn(int id, {required String token}) async {
    checkIns.add((id: id, token: token));
    return {'event_title': 'Program Test'};
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  const channel = MethodChannel('plugins.flutter.io/url_launcher');
  final calls = <MethodCall>[];

  setUp(() {
    calls.clear();
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(channel, (call) async {
          calls.add(call);
          return true;
        });
  });

  tearDown(() {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(channel, null);
  });

  test('attendanceWebCheckInUri points at the guest attendance page', () {
    final uri = attendanceWebCheckInUri(7, 'abc123');

    expect(uri.toString(), '${AppEnv.apiHost}/events/7/attend/abc123');
  });

  test('guest attendance opens in a browser view', () async {
    final uri = attendanceWebCheckInUri(7, 'abc123');

    expect(await openAttendanceWebCheckIn(uri), isTrue);
    expect(calls, hasLength(1));
    expect(calls.single.method, 'launch');
    expect(calls.single.arguments['url'], uri.toString());
    expect(calls.single.arguments['useSafariVC'], isTrue);
    expect(calls.single.arguments['useWebView'], isTrue);
  });

  test('launcher failure returns false without throwing', () async {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(channel, (call) async {
          throw PlatformException(code: 'NO_BROWSER');
        });

    expect(
      await openAttendanceWebCheckIn(attendanceWebCheckInUri(7, 'abc123')),
      isFalse,
    );
  });

  testWidgets('guest attendance deep link opens the form without login', (
    tester,
  ) async {
    final router = GoRouter(
      initialLocation: '/attend',
      routes: [
        GoRoute(
          path: '/attend',
          builder:
              (_, __) =>
                  const AttendanceCheckInScreen(eventId: 7, token: 'abc123'),
        ),
        GoRoute(
          path: '/home',
          builder: (_, __) => const Scaffold(body: Text('Home')),
        ),
      ],
    );
    addTearDown(router.dispose);

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authControllerProvider.overrideWith(_GuestAuthController.new),
        ],
        child: MaterialApp.router(
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          routerConfig: router,
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(calls, hasLength(1));
    expect(
      calls.single.arguments['url'],
      '${AppEnv.apiHost}/events/7/attend/abc123',
    );
    expect(find.byType(AlertDialog), findsNothing);
    expect(find.text('Home'), findsOneWidget);
  });

  for (final restoreMember in [true, false]) {
    testWidgets(
      'cold-start scan waits for session then ${restoreMember ? 'checks in member once' : 'opens guest form'}',
      (tester) async {
        final auth = _RestoringAuthController();
        final repository = _CheckInRepository();
        final container = ProviderContainer(
          overrides: [
            authControllerProvider.overrideWith(() => auth),
            eventRepositoryProvider.overrideWithValue(repository),
          ],
        );
        addTearDown(container.dispose);
        final router = GoRouter(
          initialLocation: '/attend',
          routes: [
            GoRoute(
              path: '/attend',
              builder:
                  (_, __) => const AttendanceCheckInScreen(
                    eventId: 7,
                    token: 'abc123',
                  ),
            ),
            GoRoute(
              path: '/home',
              builder: (_, __) => const Scaffold(body: Text('Home')),
            ),
          ],
        );
        addTearDown(router.dispose);
        await tester.pumpWidget(
          UncontrolledProviderScope(
            container: container,
            child: MaterialApp.router(
              localizationsDelegates: AppLocalizations.localizationsDelegates,
              supportedLocales: AppLocalizations.supportedLocales,
              routerConfig: router,
            ),
          ),
        );
        await tester.pump(const Duration(seconds: 2));
        expect(calls, isEmpty);
        expect(repository.checkIns, isEmpty);
        expect(find.byType(AlertDialog), findsNothing);

        auth.resolve(
          restoreMember
              ? const AuthAuthenticated(
                User(name: 'Ali', email: 'ali@test.com'),
              )
              : const AuthUnauthenticated(),
        );
        await tester.pump();
        await tester.pump(const Duration(seconds: 1));

        if (restoreMember) {
          expect(calls, isEmpty);
          expect(repository.checkIns, [(id: 7, token: 'abc123')]);
          expect(find.textContaining('Program Test'), findsOneWidget);
          auth.resolve(const AuthAuthenticated(User(name: 'Ali')));
          await tester.pump();
          expect(repository.checkIns, hasLength(1));
        } else {
          expect(repository.checkIns, isEmpty);
          expect(calls, hasLength(1));
          expect(find.text('Home'), findsOneWidget);
        }
      },
    );
  }
}
