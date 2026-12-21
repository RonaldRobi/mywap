import 'package:mywap_mobile/core/update/app_update_service.dart';

export 'package:mywap_mobile/core/update/app_update_service.dart'
    show appUpdateServiceProvider;

/// Servis palsu untuk ujian yang tidak mahu sebarang prompt kemas kini.
class NoUpdateService extends AppUpdateService {
  @override
  Future<UpdateCheckResult?> checkForUpdate() async => null;
}
