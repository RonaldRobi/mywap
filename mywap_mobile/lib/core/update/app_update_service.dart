import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:in_app_update/in_app_update.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';

final appUpdateServiceProvider = Provider<AppUpdateService>(
  (ref) => AppUpdateService(),
);

/// Versi terkini yang benar-benar ada di store untuk platform semasa.
class UpdateCheckResult {
  const UpdateCheckResult({required this.versionKey, required this.storeUrl});

  /// Kunci unik untuk "versi terkini" — dipakai untuk simpan status "Nanti".
  final String versionKey;

  /// Pautan store yang membuka halaman kemas kini platform semasa.
  final String storeUrl;
}

class AppUpdateService {
  static const _dismissedVersionKey = 'update_prompt_dismissed_version';
  static const _iosBundleId = 'com.mywap.mywapMobile';
  static const _androidPackageId = 'com.mywap.mywap_mobile';

  /// Semak versi terkini dari store sebenar.
  ///
  /// Pulangkan `null` jika tiada kemas kini, atau store tidak dapat dicapai.
  /// Perbandingan dibuat secara numerik supaya tidak tersalah tanda (contoh
  /// "2.10.0" dianggap lebih lama dari "2.9.0"), dan supaya data Play yang
  /// basi tidak mencetuskan prompt selepas pengguna sudah kemas kini.
  Future<UpdateCheckResult?> checkForUpdate() async {
    if (_isAndroid) return _checkAndroid();
    if (_isIos) return _checkIos();
    return null;
  }

  Future<bool> isDismissed(String versionKey) async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(_dismissedVersionKey) == versionKey;
  }

  Future<void> dismiss(String versionKey) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_dismissedVersionKey, versionKey);
  }

  Future<bool> openStore(UpdateCheckResult update) async {
    try {
      return await launchUrl(
        Uri.parse(update.storeUrl),
        mode: LaunchMode.externalApplication,
      );
    } catch (_) {
      return false;
    }
  }

  bool get _isAndroid =>
      !kIsWeb && defaultTargetPlatform == TargetPlatform.android;

  bool get _isIos => !kIsWeb && defaultTargetPlatform == TargetPlatform.iOS;

  Future<UpdateCheckResult?> _checkAndroid() async {
    final info = await InAppUpdate.checkForUpdate();
    final availableCode = info.availableVersionCode;

    final indicatesUpdate =
        info.updateAvailability == UpdateAvailability.updateAvailable ||
        info.updateAvailability ==
            UpdateAvailability.developerTriggeredUpdateInProgress;

    // Jangan baca versi terpasang (PackageInfo) melainkan Play memang melapor
    // ada kemas kini, jadi tiada kerja tambahan untuk pengguna yang terkini.
    if (!indicatesUpdate) return null;

    final installedBuild = await _installedBuild();
    if (!shouldPromptAndroid(
      installedBuild: installedBuild,
      availableVersionCode: availableCode,
      indicatesUpdate: true,
    )) {
      return null;
    }

    return UpdateCheckResult(
      versionKey: 'android:$availableCode',
      storeUrl:
          'https://play.google.com/store/apps/details?id=$_androidPackageId',
    );
  }

  Future<UpdateCheckResult?> _checkIos() async {
    final installedVersion = (await PackageInfo.fromPlatform()).version;
    final dio = Dio(
      BaseOptions(
        connectTimeout: const Duration(seconds: 8),
        receiveTimeout: const Duration(seconds: 8),
      ),
    );
    final response = await dio.get<dynamic>(
      'https://itunes.apple.com/lookup',
      queryParameters: {'bundleId': _iosBundleId, 'country': 'my'},
    );

    final results = (response.data is Map) ? response.data['results'] : null;
    if (results is! List || results.isEmpty) return null;

    final first = results.first;
    if (first is! Map) return null;

    final latestVersion = first['version']?.toString();
    if (latestVersion == null || latestVersion.isEmpty) return null;

    if (compareVersions(latestVersion, installedVersion) <= 0) return null;

    final trackViewUrl = first['trackViewUrl']?.toString();
    final trackId = first['trackId'];
    final storeUrl =
        (trackViewUrl != null && trackViewUrl.isNotEmpty)
            ? trackViewUrl
            : 'https://apps.apple.com/my/app/id$trackId';

    return UpdateCheckResult(
      versionKey: 'ios:$latestVersion',
      storeUrl: storeUrl,
    );
  }

  Future<int> _installedBuild() async {
    final buildNumber = (await PackageInfo.fromPlatform()).buildNumber;
    return int.tryParse(buildNumber) ?? 0;
  }
}

/// Logik tulen untuk tentukan sama ada Android patut tunjuk prompt.
///
/// Wajib ada `availableVersionCode > installedBuild` (bandingan numerik).
/// Ini penting: Play kadangkala masih lapor `updateAvailable` selepas
/// pengguna sudah kemas kini (cache). Tanpa semakan numerik ini, prompt akan
/// muncul semula walaupun app sudah versi terkini.
bool shouldPromptAndroid({
  required int installedBuild,
  required int? availableVersionCode,
  required bool indicatesUpdate,
}) {
  if (!indicatesUpdate) return false;
  if (availableVersionCode == null) return false;
  return availableVersionCode > installedBuild;
}

/// Banding dua versi marketing (cth. "2.10.0" vs "2.9.0") secara numerik.
/// Positif jika [a] lebih baharu dari [b].
int compareVersions(String a, String b) {
  final pa = a.split('.').map(_leadingInt).toList();
  final pb = b.split('.').map(_leadingInt).toList();
  final length = pa.length > pb.length ? pa.length : pb.length;
  for (var i = 0; i < length; i++) {
    final va = i < pa.length ? pa[i] : 0;
    final vb = i < pb.length ? pb[i] : 0;
    if (va != vb) return va.compareTo(vb);
  }
  return 0;
}

int _leadingInt(String segment) {
  final match = RegExp(r'^\d+').stringMatch(segment.trim());
  return match == null ? 0 : int.parse(match);
}
