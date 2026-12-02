import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:in_app_update/in_app_update.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';

final androidUpdateServiceProvider = Provider<AndroidUpdateService>(
  (ref) => AndroidUpdateService(),
);

class AndroidUpdateService {
  static const _requiredBuildKey = 'android_required_update_build';

  Future<int> installedBuild() async =>
      int.parse((await PackageInfo.fromPlatform()).buildNumber);

  Future<bool> hasCachedUpdate() async {
    final prefs = await SharedPreferences.getInstance();
    final requiredBuild = prefs.getInt(_requiredBuildKey);
    if (requiredBuild == null) return false;
    if (await installedBuild() < requiredBuild) return true;
    await prefs.remove(_requiredBuildKey);
    return false;
  }

  Future<void> remember(AppUpdateInfo info) async {
    final prefs = await SharedPreferences.getInstance();
    if (info.updateAvailability == UpdateAvailability.updateNotAvailable) {
      await prefs.remove(_requiredBuildKey);
    } else if (info.availableVersionCode != null &&
        info.availableVersionCode! > 0 &&
        (info.updateAvailability == UpdateAvailability.updateAvailable ||
            info.updateAvailability ==
                UpdateAvailability.developerTriggeredUpdateInProgress)) {
      await prefs.setInt(_requiredBuildKey, info.availableVersionCode!);
    }
  }

  Future<AppUpdateInfo> check() => InAppUpdate.checkForUpdate();

  Future<AppUpdateResult> update() => InAppUpdate.performImmediateUpdate();

  Future<bool> openStore() => launchUrl(
    Uri.https('play.google.com', '/store/apps/details', {
      'id': 'com.mywap.mywap_mobile',
    }),
    mode: LaunchMode.externalApplication,
  );
}
