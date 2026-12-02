import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/formatters.dart';
import '../../../shared/l10n/l10n.dart';
import '../../../shared/theme/app_colors.dart';
import '../../auth/application/auth_controller.dart';
import '../../events/application/event_providers.dart';
import '../application/attendance_web_check_in.dart';

/// Sasaran deep link: `/events/{id}/attend/{token}`.
///
/// Dibuka terus daripada pautan Universal Link / App Link (QR program),
/// tanpa perlu membuka skrin kamera. Rekod kehadiran secara automatik:
/// - Ahli login → check-in terus (walk-in disokong backend).
/// - Belum login → borang kehadiran tetamu dibuka di pelayar.
class AttendanceCheckInScreen extends ConsumerStatefulWidget {
  const AttendanceCheckInScreen({
    super.key,
    required this.eventId,
    required this.token,
  });

  final int eventId;
  final String token;

  @override
  ConsumerState<AttendanceCheckInScreen> createState() =>
      _AttendanceCheckInScreenState();
}

class _AttendanceCheckInScreenState
    extends ConsumerState<AttendanceCheckInScreen> {
  bool _started = false;

  @override
  void initState() {
    super.initState();
    ref.listenManual(authControllerProvider, (_, next) {
      if (next is! AuthLoading) {
        Future.microtask(_begin);
      }
    });
    // Tunggu satu bingkai supaya navigasi selesai sebelum dialog/check-in.
    WidgetsBinding.instance.addPostFrameCallback((_) => _begin());
  }

  Future<void> _begin() async {
    if (_started || !mounted) return;
    final auth = ref.read(authControllerProvider);
    if (auth is AuthLoading) return;
    _started = true;

    if (auth is! AuthAuthenticated) {
      await _openGuestCheckIn();
      return;
    }
    await _checkWindowThenSubmit();
  }

  /// Semak tetingkap kehadiran sebelum menghantar check-in supaya pengguna
  /// tidak nampak seolah-olah kehadiran sah di luar tempoh yang dibenarkan.
  Future<void> _checkWindowThenSubmit() async {
    try {
      final detail = await ref
          .read(eventRepositoryProvider)
          .detail(widget.eventId);
      final event = detail.event;

      if (event != null && event.attendance_open == false) {
        if (!mounted) return;
        final opensAt =
            DateTime.tryParse(event.attendance_opens_at ?? '')?.toLocal();
        final closesAt =
            DateTime.tryParse(event.attendance_closes_at ?? '')?.toLocal();
        await _showWindowClosed(opensAt, closesAt);
        return;
      }
    } catch (_) {
      // Jika butiran gagal dimuatkan, biar backend yang tentukan.
    }

    await _submit();
  }

  Future<void> _showWindowClosed(DateTime? opensAt, DateTime? closesAt) async {
    await showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder:
          (dialogContext) => AlertDialog(
            icon: const Icon(
              Icons.schedule,
              color: AppColors.warning,
              size: 40,
            ),
            title: Text(context.l10n.scanAttendanceClosedTitle),
            content: Text(
              context.l10n.scanAttendanceClosedBody(
                Formatters.datetime(opensAt),
                Formatters.datetime(closesAt),
              ),
            ),
            actions: [
              TextButton(
                onPressed: () {
                  Navigator.of(dialogContext).pop();
                  if (mounted) context.go('/home');
                },
                child: Text(context.l10n.scanCloseButton),
              ),
            ],
          ),
    );
  }

  /// Tetamu tanpa akaun merekod kehadiran melalui borang web yang sama.
  Future<void> _openGuestCheckIn() async {
    final opened = await openAttendanceWebCheckIn(
      attendanceWebCheckInUri(widget.eventId, widget.token),
    );
    if (!mounted) return;
    if (opened) {
      context.go('/home');
      return;
    }
    await _showOpenFailed();
  }

  Future<void> _showOpenFailed() async {
    await showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder:
          (dialogContext) => AlertDialog(
            icon: const Icon(
              Icons.error_outline,
              color: AppColors.error,
              size: 40,
            ),
            title: Text(context.l10n.scanFailedTitle),
            content: Text(context.l10n.scanUnexpectedErrorRetry),
            actions: [
              TextButton(
                onPressed: () {
                  Navigator.of(dialogContext).pop();
                  if (mounted) context.go('/home');
                },
                child: Text(context.l10n.scanCloseButton),
              ),
            ],
          ),
    );
  }

  Future<void> _submit() async {
    try {
      final result = await ref
          .read(eventRepositoryProvider)
          .checkIn(widget.eventId, token: widget.token);
      if (!mounted) return;
      await _showResult(
        success: true,
        message: context.l10n.scanCheckInSuccess(
          result['event_title']?.toString() ?? context.l10n.scanThisProgram,
        ),
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      await _showResult(success: false, message: e.message);
    } catch (_) {
      if (!mounted) return;
      await _showResult(
        success: false,
        message: context.l10n.scanUnexpectedErrorRetry,
      );
    }
  }

  Future<void> _showResult({
    required bool success,
    required String message,
  }) async {
    await showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder:
          (dialogContext) => AlertDialog(
            icon: Icon(
              success ? Icons.check_circle_outline : Icons.error_outline,
              color: success ? AppColors.success : AppColors.error,
              size: 40,
            ),
            title: Text(
              success
                  ? context.l10n.scanAttendanceVerifiedTitle
                  : context.l10n.scanFailedTitle,
            ),
            content: Text(message),
            actions: [
              if (success)
                FilledButton(
                  onPressed: () {
                    Navigator.of(dialogContext).pop();
                    if (mounted) context.go('/dashboard');
                  },
                  child: Text(context.l10n.scanDoneButton),
                )
              else
                TextButton(
                  onPressed: () {
                    Navigator.of(dialogContext).pop();
                    if (mounted) context.go('/dashboard');
                  },
                  child: Text(context.l10n.scanCloseButton),
                ),
            ],
          ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.pageBackground,
      appBar: AppBar(title: Text(context.l10n.scanProgramAttendanceTitle)),
      body: const Center(child: CircularProgressIndicator()),
    );
  }
}
