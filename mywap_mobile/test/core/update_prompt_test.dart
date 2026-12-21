import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:mywap_mobile/core/update/app_update_service.dart';
import 'package:mywap_mobile/core/update/update_prompt_gate.dart';
import 'package:mywap_mobile/shared/l10n/app_localizations.dart';
import 'package:mywap_mobile/shared/theme/app_theme.dart';

class _FakeService extends AppUpdateService {
  UpdateCheckResult? result;
  Object? error;
  bool dismissed = false;
  bool storeOpened = false;
  int checks = 0;

  @override
  Future<UpdateCheckResult?> checkForUpdate() async {
    checks++;
    if (error != null) throw error!;
    return result;
  }

  @override
  Future<bool> isDismissed(String versionKey) async => dismissed;

  @override
  Future<void> dismiss(String versionKey) async {
    dismissed = true;
  }

  @override
  Future<bool> openStore(UpdateCheckResult update) async {
    storeOpened = true;
    return true;
  }
}

const _update = UpdateCheckResult(
  versionKey: 'android:47',
  storeUrl:
      'https://play.google.com/store/apps/details?id=com.mywap.mywap_mobile',
);

Future<void> _pump(WidgetTester tester, _FakeService service) async {
  await tester.pumpWidget(
    ProviderScope(
      overrides: [appUpdateServiceProvider.overrideWithValue(service)],
      child: MaterialApp(
        theme: AppTheme.light,
        locale: const Locale('ms'),
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        builder: (context, child) => UpdatePromptGate(child: child!),
        home: const Scaffold(body: Text('App content')),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  group('compareVersions', () {
    test('compares numerically, not lexically', () {
      expect(compareVersions('2.10.0', '2.9.0'), greaterThan(0));
      expect(compareVersions('2.9.0', '2.10.0'), lessThan(0));
      expect(compareVersions('2.7.0', '2.7.0'), 0);
      expect(compareVersions('2.7.1', '2.7.0'), greaterThan(0));
      expect(compareVersions('2.7', '2.7.0'), 0);
    });
  });

  group('shouldPromptAndroid', () {
    test('only when available build is strictly newer', () {
      expect(
        shouldPromptAndroid(
          installedBuild: 46,
          availableVersionCode: 47,
          indicatesUpdate: true,
        ),
        isTrue,
      );
      expect(
        shouldPromptAndroid(
          installedBuild: 47,
          availableVersionCode: 47,
          indicatesUpdate: true,
        ),
        isFalse,
      );
      expect(
        shouldPromptAndroid(
          installedBuild: 47,
          availableVersionCode: 47,
          indicatesUpdate: false,
        ),
        isFalse,
      );
    });
  });

  group('UpdatePromptGate', () {
    testWidgets('no prompt when up to date', (tester) async {
      final service = _FakeService();
      await _pump(tester, service);
      expect(find.text('App content'), findsOneWidget);
      expect(find.text('Versi baharu tersedia'), findsNothing);
    });

    testWidgets('shows prompt when a newer version exists', (tester) async {
      final service = _FakeService()..result = _update;
      await _pump(tester, service);
      expect(find.text('Versi baharu tersedia'), findsOneWidget);
      expect(find.text('Kemas kini sekarang'), findsOneWidget);
      expect(find.text('Nanti'), findsOneWidget);
      expect(find.text('App content'), findsOneWidget);
    });

    testWidgets('Nanti dismisses and stays hidden for this version', (
      tester,
    ) async {
      final service = _FakeService()..result = _update;
      await _pump(tester, service);
      await tester.tap(find.text('Nanti'));
      await tester.pumpAndSettle();
      expect(service.dismissed, isTrue);
      expect(find.text('Versi baharu tersedia'), findsNothing);
      expect(find.text('App content'), findsOneWidget);

      // Next launch with the same latest version stays silent.
      await tester.pumpWidget(const SizedBox());
      await _pump(tester, service);
      expect(find.text('Versi baharu tersedia'), findsNothing);
    });

    testWidgets('update button opens the store', (tester) async {
      final service = _FakeService()..result = _update;
      await _pump(tester, service);
      await tester.tap(find.text('Kemas kini sekarang'));
      await tester.pumpAndSettle();
      expect(service.storeOpened, isTrue);
    });

    testWidgets('prompt disappears once the update is installed', (
      tester,
    ) async {
      final service = _FakeService()..result = _update;
      await _pump(tester, service);
      expect(find.text('Versi baharu tersedia'), findsOneWidget);

      // User updates; on resume the store reports no update.
      service.result = null;
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pumpAndSettle();
      expect(find.text('Versi baharu tersedia'), findsNothing);
      expect(find.text('App content'), findsOneWidget);
    });

    testWidgets('offline check fails silently', (tester) async {
      final service = _FakeService()..error = StateError('Offline');
      await _pump(tester, service);
      expect(find.text('App content'), findsOneWidget);
      expect(find.text('Versi baharu tersedia'), findsNothing);
    });
  });
}
