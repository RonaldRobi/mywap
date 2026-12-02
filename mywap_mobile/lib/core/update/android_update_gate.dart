import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:in_app_update/in_app_update.dart';

import '../../shared/l10n/l10n.dart';
import '../../shared/theme/app_colors.dart';
import 'android_update_service.dart';

class AndroidUpdateGate extends ConsumerStatefulWidget {
  const AndroidUpdateGate({super.key, required this.child, this.onReady});

  final Widget child;
  final VoidCallback? onReady;

  @override
  ConsumerState<AndroidUpdateGate> createState() => _AndroidUpdateGateState();
}

class _AndroidUpdateGateState extends ConsumerState<AndroidUpdateGate>
    with WidgetsBindingObserver {
  bool _checking = true;
  bool _required = false;
  bool _busy = false;
  bool _failed = false;
  bool _operationPending = false;

  bool get _isAndroid =>
      !kIsWeb && defaultTargetPlatform == TargetPlatform.android;

  @override
  void initState() {
    super.initState();
    if (_isAndroid) {
      WidgetsBinding.instance.addObserver(this);
      unawaited(_check());
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) unawaited(_check());
  }

  bool _needsUpdate(AppUpdateInfo info) =>
      info.updateAvailability == UpdateAvailability.updateAvailable ||
      info.updateAvailability ==
          UpdateAvailability.developerTriggeredUpdateInProgress;

  void _notifyReady() {
    if (_checking || _required) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted && !_checking && !_required) widget.onReady?.call();
    });
  }

  Future<void> _check() async {
    if (_operationPending) return;
    _operationPending = true;
    try {
      final service = ref.read(androidUpdateServiceProvider);
      if (_checking) {
        try {
          final cached = await service.hasCachedUpdate().timeout(
            const Duration(seconds: 2),
          );
          if (!mounted) return;
          _required = cached;
        } catch (_) {
          // Metadata tempatan gagal tidak menghalang semakan Google Play.
        }
      }
      final info = await ref
          .read(androidUpdateServiceProvider)
          .check()
          .timeout(const Duration(seconds: 10));
      if (!mounted) return;
      setState(() {
        if (info.updateAvailability != UpdateAvailability.unknown) {
          _required = _needsUpdate(info);
        }
      });
      await service.remember(info).timeout(const Duration(seconds: 2));
    } catch (_) {
      // Play mungkin tidak tersedia semasa offline atau untuk pemasangan ujian.
      // Kekalkan sekatan jika kemas kini sudah dikenal pasti sebelumnya.
    } finally {
      _operationPending = false;
      if (mounted) {
        setState(() => _checking = false);
        _notifyReady();
      }
    }
  }

  Future<void> _update() async {
    if (_operationPending) return;
    _operationPending = true;
    setState(() {
      _busy = true;
      _failed = false;
    });
    try {
      final service = ref.read(androidUpdateServiceProvider);
      // Play memerlukan AppUpdateInfo baharu untuk setiap cubaan.
      final info = await service.check().timeout(const Duration(seconds: 10));
      if (!mounted) return;
      if (info.updateAvailability == UpdateAvailability.updateNotAvailable) {
        await service.remember(info).timeout(const Duration(seconds: 2));
        if (!mounted) return;
        setState(() => _required = false);
        return;
      }
      if (info.updateAvailability == UpdateAvailability.unknown) {
        throw StateError('Update availability unknown');
      }
      if (info.immediateUpdateAllowed ||
          info.updateAvailability ==
              UpdateAvailability.developerTriggeredUpdateInProgress) {
        final result = await service.update();
        if (!mounted) return;
        if (result != AppUpdateResult.success) {
          setState(() => _failed = true);
          return;
        }
      } else if (!await service.openStore()) {
        throw StateError('Cannot open Google Play');
      }
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    } finally {
      _operationPending = false;
      if (mounted) {
        setState(() => _busy = false);
        _notifyReady();
      }
    }
    if (mounted) await _check();
  }

  @override
  Widget build(BuildContext context) {
    if (!_isAndroid || (!_checking && !_required)) return widget.child;

    final l10n = context.l10n;
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.dark.copyWith(
        statusBarColor: Colors.transparent,
        systemNavigationBarColor: AppColors.pageBackground,
      ),
      child: Scaffold(
        backgroundColor: AppColors.pageBackground,
        body: SafeArea(
          child: LayoutBuilder(
            builder:
                (context, constraints) => SingleChildScrollView(
                  padding: const EdgeInsets.all(24),
                  child: ConstrainedBox(
                    constraints: BoxConstraints(
                      minHeight: (constraints.maxHeight - 48).clamp(
                        0,
                        double.infinity,
                      ),
                    ),
                    child: Center(
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 440),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              _checking
                                  ? l10n.updateChecking
                                  : l10n.updateRequiredTitle,
                              style: Theme.of(context).textTheme.headlineSmall,
                            ),
                            if (_checking) ...[
                              const SizedBox(height: 24),
                              LinearProgressIndicator(
                                semanticsLabel: l10n.updateChecking,
                              ),
                            ] else ...[
                              const SizedBox(height: 12),
                              Text(
                                l10n.updateRequiredBody,
                                style: Theme.of(context).textTheme.bodyLarge,
                              ),
                              const SizedBox(height: 32),
                              FilledButton(
                                onPressed: _busy ? null : _update,
                                style: FilledButton.styleFrom(
                                  minimumSize: const Size(48, 56),
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 24,
                                    vertical: 16,
                                  ),
                                ),
                                child: Text(
                                  _busy
                                      ? l10n.updateOpening
                                      : l10n.updateGooglePlay,
                                  textAlign: TextAlign.center,
                                ),
                              ),
                              if (_failed) ...[
                                const SizedBox(height: 16),
                                Semantics(
                                  liveRegion: true,
                                  child: Text(
                                    l10n.updateFailed,
                                    style: Theme.of(context)
                                        .textTheme
                                        .bodyMedium
                                        ?.copyWith(color: AppColors.error),
                                  ),
                                ),
                              ],
                            ],
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
          ),
        ),
      ),
    );
  }
}
