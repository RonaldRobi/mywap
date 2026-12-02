import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:in_app_update/in_app_update.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:mywap_mobile/core/update/android_update_gate.dart';
import 'package:mywap_mobile/core/update/android_update_service.dart';
import 'package:mywap_mobile/shared/l10n/l10n.dart';
import 'package:mywap_mobile/shared/theme/app_theme.dart';
import 'package:mywap_mobile/app.dart';
import 'package:mywap_mobile/core/constants/prefs_keys.dart';
import 'package:mywap_mobile/core/deeplink/deep_links.dart';
import 'package:mywap_mobile/features/auth/application/auth_controller.dart';
import 'package:mywap_mobile/features/auth/data/models/user.dart';
import 'package:mywap_mobile/features/events/application/event_providers.dart';
import 'package:mywap_mobile/features/events/data/event_repository.dart';
import 'package:mywap_mobile/features/events/data/models/event.dart';
import 'package:mywap_mobile/features/member/application/member_providers.dart';
import 'package:mywap_mobile/features/member/data/models/dashboard_data.dart';

AppUpdateInfo _info({
  UpdateAvailability availability = UpdateAvailability.updateAvailable,
  bool immediate = true,
}) => AppUpdateInfo(
  updateAvailability: availability,
  immediateUpdateAllowed: immediate,
  immediateAllowedPreconditions: const [],
  flexibleUpdateAllowed: true,
  flexibleAllowedPreconditions: const [],
  availableVersionCode: 99,
  installStatus: InstallStatus.unknown,
  packageName: 'com.mywap.mywap_mobile',
  clientVersionStalenessDays: 0,
  updatePriority: 0,
);

class _Service extends AndroidUpdateService {
  AppUpdateInfo info = _info();
  Object? error;
  AppUpdateResult result = AppUpdateResult.userDeniedUpdate;
  bool storeOpened = true;
  int checks = 0;
  int updates = 0;
  int storeOpens = 0;
  int build = 45;
  Completer<AppUpdateInfo>? pending;

  @override
  Future<int> installedBuild() async => build;

  @override
  Future<AppUpdateInfo> check() async {
    checks++;
    if (error != null) throw error!;
    return pending?.future ?? info;
  }

  @override
  Future<AppUpdateResult> update() async {
    updates++;
    if (result == AppUpdateResult.success) {
      build = 99;
      info = _info(availability: UpdateAvailability.updateNotAvailable);
    }
    return result;
  }

  @override
  Future<bool> openStore() async {
    storeOpens++;
    return storeOpened;
  }
}

class _Auth extends AuthController {
  @override
  AuthState build() => const AuthLoading();

  void restore() =>
      state = const AuthAuthenticated(
        User(name: 'Ahli Ujian', profile_completed_at: '2026-11-27'),
      );
}

class _Events implements EventRepository {
  int checkIns = 0;

  @override
  Future<EventDetail> detail(int id) async => const EventDetail();

  @override
  Future<Map<String, dynamic>> checkIn(int id, {required String token}) async {
    checkIns++;
    return {'event_title': 'Program Ujian'};
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Future<void> _pump(
  WidgetTester tester,
  _Service service, {
  Locale locale = const Locale('ms'),
  double textScale = 1,
}) async {
  await tester.pumpWidget(
    ProviderScope(
      overrides: [androidUpdateServiceProvider.overrideWithValue(service)],
      child: MaterialApp(
        theme: AppTheme.light,
        locale: locale,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        builder:
            (context, child) => MediaQuery(
              data: MediaQuery.of(
                context,
              ).copyWith(textScaler: TextScaler.linear(textScale)),
              child: AndroidUpdateGate(child: child!),
            ),
        home: const Scaffold(body: Text('App content')),
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
}

Future<void> _resume(WidgetTester tester) async {
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
  await tester.pumpAndSettle();
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  testWidgets(
    'iOS never checks Google Play or blocks the app',
    (tester) async {
      final service = _Service();
      await _pump(tester, service);
      expect(service.checks, 0);
      expect(find.text('App content'), findsOneWidget);
    },
    variant: TargetPlatformVariant.only(TargetPlatform.iOS),
  );

  testWidgets('current Android build has no update prompt', (tester) async {
    final service =
        _Service()
          ..info = _info(availability: UpdateAvailability.updateNotAvailable);
    await _pump(tester, service);
    expect(find.text('App content'), findsOneWidget);
    expect(find.byType(FilledButton), findsNothing);
  });

  testWidgets('startup waits for Play before mounting app content', (
    tester,
  ) async {
    final service = _Service()..pending = Completer<AppUpdateInfo>();
    await _pump(tester, service);
    expect(find.text('App content'), findsNothing);
    expect(find.byType(LinearProgressIndicator), findsOneWidget);
    service.pending!.complete(_info());
    await tester.pumpAndSettle();
    expect(find.byType(FilledButton), findsOneWidget);
    expect(find.text('App content'), findsNothing);
  });

  testWidgets('cancel keeps one gate; resume does not reopen native prompts', (
    tester,
  ) async {
    final service = _Service();
    await _pump(tester, service);
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    expect(service.updates, 1);
    expect(find.text('App content'), findsNothing);
    expect(find.textContaining('Kemas kini belum selesai'), findsOneWidget);
    await _resume(tester);
    await _resume(tester);
    expect(service.updates, 1);
    expect(find.byType(FilledButton), findsOneWidget);
  });

  testWidgets('successful update clears gate and does not prompt on resume', (
    tester,
  ) async {
    final service = _Service()..result = AppUpdateResult.success;
    await _pump(tester, service);
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    expect(find.text('App content'), findsOneWidget);
    await _resume(tester);
    expect(find.byType(FilledButton), findsNothing);
    expect(service.updates, 1);
    expect(await service.hasCachedUpdate(), isFalse);
  });

  testWidgets('store fallback remains blocked until updated build returns', (
    tester,
  ) async {
    final service = _Service()..info = _info(immediate: false);
    await _pump(tester, service);
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    expect(service.storeOpens, 1);
    expect(find.text('App content'), findsNothing);
    service.info = _info(availability: UpdateAvailability.updateNotAvailable);
    await _resume(tester);
    expect(find.text('App content'), findsOneWidget);
  });

  testWidgets('failed retry and offline resume cannot clear known update', (
    tester,
  ) async {
    final service = _Service();
    await _pump(tester, service);
    service.error = StateError('Offline');
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    await _resume(tester);
    expect(find.text('App content'), findsNothing);
    expect(find.byType(FilledButton), findsOneWidget);
  });

  testWidgets('cached update blocks offline relaunch until installed', (
    tester,
  ) async {
    final service = _Service()..error = StateError('Offline');
    await service.remember(_info());
    await _pump(tester, service);
    expect(find.text('App content'), findsNothing);
    await tester.pumpWidget(const SizedBox());
    service.build = 99;
    await _pump(tester, service);
    expect(find.text('App content'), findsOneWidget);
    expect(await service.hasCachedUpdate(), isFalse);
  });

  testWidgets('unavailable Play on first check does not lock out users', (
    tester,
  ) async {
    final service = _Service()..error = StateError('Play not installed');
    await _pump(tester, service);
    expect(find.text('App content'), findsOneWidget);
  });

  testWidgets('timeout releases startup and ignores late results on dispose', (
    tester,
  ) async {
    final service = _Service()..pending = Completer<AppUpdateInfo>();
    await _pump(tester, service);
    await tester.pump(const Duration(seconds: 11));
    expect(find.text('App content'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    service.pending!.complete(_info());
    await tester.pump();
    expect(tester.takeException(), isNull);
  });

  testWidgets('interrupted immediate update can be continued', (tester) async {
    final service =
        _Service()
          ..info = _info(
            availability: UpdateAvailability.developerTriggeredUpdateInProgress,
            immediate: false,
          );
    await _pump(tester, service);
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    expect(service.updates, 1);
    expect(service.storeOpens, 0);
    expect(find.text('App content'), findsNothing);
  });

  testWidgets('cold-start QR survives auth restoring behind update check', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({
      onboardingCompletedKey: true,
      appLanguageKey: 'ms',
    });
    final service = _Service()..pending = Completer<AppUpdateInfo>();
    final auth = _Auth();
    final events = _Events();
    final container = ProviderContainer(
      overrides: [
        androidUpdateServiceProvider.overrideWithValue(service),
        authControllerProvider.overrideWith(() => auth),
        eventRepositoryProvider.overrideWithValue(events),
        memberDashboardProvider.overrideWith(
          (ref) async => const DashboardData(),
        ),
        pendingDeepLinkProvider.overrideWith(
          (ref) => '/events/7/attend/abc123',
        ),
      ],
    );
    addTearDown(container.dispose);
    await tester.pumpWidget(
      UncontrolledProviderScope(container: container, child: const MyWapApp()),
    );
    await tester.pump();
    auth.restore();
    await tester.pump(const Duration(seconds: 3));
    expect(events.checkIns, 0);
    service.pending!.complete(
      _info(availability: UpdateAvailability.updateNotAvailable),
    );
    await tester.pump();
    await tester.pump(const Duration(seconds: 1));
    expect(events.checkIns, 1);
    expect(find.textContaining('Program Ujian'), findsOneWidget);
    expect(container.read(pendingDeepLinkProvider), isNull);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pump(const Duration(seconds: 1));
    expect(events.checkIns, 1);
  });

  for (final locale in [const Locale('ms'), const Locale('en')]) {
    testWidgets('small viewport and 200% text fit in ${locale.languageCode}', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 568);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await _pump(tester, _Service(), locale: locale, textScale: 2);
      await tester.ensureVisible(find.byType(FilledButton));
      expect(tester.takeException(), isNull);
      final size = tester.getSize(find.byType(FilledButton));
      expect(size.height, greaterThanOrEqualTo(48));
      expect(size.width, lessThanOrEqualTo(272));
    });
  }
}
