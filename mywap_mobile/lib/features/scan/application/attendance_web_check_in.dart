import 'package:url_launcher/url_launcher.dart';

import '../../../core/constants/app_env.dart';

/// Halaman kehadiran web yang menerima tetamu tanpa akaun.
Uri attendanceWebCheckInUri(int eventId, String token) {
  final host =
      AppEnv.apiHost.endsWith('/')
          ? AppEnv.apiHost.substring(0, AppEnv.apiHost.length - 1)
          : AppEnv.apiHost;
  return Uri.parse('$host/events/$eventId/attend/$token');
}

/// Buka borang kehadiran tetamu dalam pelayar peranti.
Future<bool> openAttendanceWebCheckIn(Uri uri) async {
  try {
    if (await launchUrl(uri, mode: LaunchMode.inAppBrowserView)) return true;
  } catch (_) {}

  try {
    return await launchUrl(uri, mode: LaunchMode.externalApplication);
  } catch (_) {
    return false;
  }
}
