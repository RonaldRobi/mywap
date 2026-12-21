import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../shared/l10n/l10n.dart';
import '../../shared/theme/app_colors.dart';
import 'app_update_service.dart';

/// Papar prompt kemas kini lembut sekali per versi. App tetap berfungsi di
/// belakang; pengguna boleh pilih "Kemas kini sekarang" atau "Nanti".
///
/// Status "Nanti" disimpan ikut versi terkini. Bila pengguna sudah kemas kini
/// ke versi terkini, semakan store tidak lagi mengesan kemas kini jadi prompt
/// tidak akan muncul lagi.
class UpdatePromptGate extends ConsumerStatefulWidget {
  const UpdatePromptGate({super.key, required this.child, this.onReady});

  final Widget child;
  final VoidCallback? onReady;

  @override
  ConsumerState<UpdatePromptGate> createState() => _UpdatePromptGateState();
}

class _UpdatePromptGateState extends ConsumerState<UpdatePromptGate>
    with WidgetsBindingObserver {
  UpdateCheckResult? _prompt;
  bool _checking = false;
  bool _opening = false;

  @override
  void initState() {
    super.initState();
    if (!kIsWeb) {
      WidgetsBinding.instance.addObserver(this);
      unawaited(_check());
    }
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.onReady?.call();
    });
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

  Future<void> _check() async {
    if (_checking) return;
    _checking = true;
    try {
      final service = ref.read(appUpdateServiceProvider);
      final result = await service.checkForUpdate().timeout(
        const Duration(seconds: 12),
      );
      if (!mounted) return;
      if (result == null) {
        if (_prompt != null) setState(() => _prompt = null);
        return;
      }
      final dismissed = await service.isDismissed(result.versionKey);
      if (!mounted) return;
      setState(() {
        _prompt = dismissed ? null : result;
      });
    } catch (_) {
      // Luar talian atau store tidak tersedia: jangan tunjuk prompt.
    } finally {
      _checking = false;
    }
  }

  Future<void> _openStore() async {
    final prompt = _prompt;
    if (prompt == null || _opening) return;
    setState(() => _opening = true);
    try {
      await ref.read(appUpdateServiceProvider).openStore(prompt);
    } catch (_) {
      // Abaikan; butang boleh dicuba semula.
    } finally {
      if (mounted) setState(() => _opening = false);
    }
  }

  Future<void> _dismiss() async {
    final prompt = _prompt;
    if (prompt == null) return;
    setState(() => _prompt = null);
    try {
      await ref.read(appUpdateServiceProvider).dismiss(prompt.versionKey);
    } catch (_) {
      // Gagal simpan status tidak menghalang penutupan prompt.
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!kIsWeb && _prompt != null) {
      return _UpdatePromptOverlay(
        opening: _opening,
        onUpdate: _openStore,
        onLater: _dismiss,
        child: widget.child,
      );
    }
    return widget.child;
  }
}

class _UpdatePromptOverlay extends StatelessWidget {
  const _UpdatePromptOverlay({
    required this.child,
    required this.opening,
    required this.onUpdate,
    required this.onLater,
  });

  final Widget child;
  final bool opening;
  final VoidCallback onUpdate;
  final VoidCallback onLater;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Stack(
      children: [
        child,
        const Positioned.fill(
          child: ModalBarrier(dismissible: false, color: Colors.black54),
        ),
        Positioned.fill(
          child: SafeArea(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(24),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 380),
                  child: Material(
                    color: AppColors.white,
                    borderRadius: BorderRadius.circular(20),
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(
                            l10n.updatePromptTitle,
                            style: Theme.of(context).textTheme.titleLarge,
                          ),
                          const SizedBox(height: 12),
                          Text(
                            l10n.updatePromptBody,
                            style: Theme.of(context).textTheme.bodyMedium,
                          ),
                          const SizedBox(height: 24),
                          FilledButton(
                            onPressed: opening ? null : onUpdate,
                            style: FilledButton.styleFrom(
                              minimumSize: const Size(48, 52),
                            ),
                            child: Text(
                              l10n.updatePromptNow,
                              textAlign: TextAlign.center,
                            ),
                          ),
                          const SizedBox(height: 8),
                          TextButton(
                            onPressed: opening ? null : onLater,
                            style: TextButton.styleFrom(
                              minimumSize: const Size(48, 48),
                            ),
                            child: Text(l10n.updatePromptLater),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}
