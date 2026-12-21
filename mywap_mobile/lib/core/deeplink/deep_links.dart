import 'dart:async';

import 'package:app_links/app_links.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

/// Laluan deep link yang menunggu untuk diarahkan selepas auth selesai.
///
/// Deep link boleh tiba lebih awal daripada auth restore (cold start), jadi
/// kita simpan dulu dan hantar selepas session siap — lihat `_tryRoute` dalam
/// `app.dart` dan pengendalian dalam `splash_screen.dart`.
final pendingDeepLinkProvider = StateProvider<String?>((ref) => null);

/// Path yang app boleh halakan terus (deep link sebenar). Mesti sepadan
/// dengan `android:pathPrefix` dalam AndroidManifest.xml dan `ios_paths`
/// dalam `config/deeplink.php` (backend).
bool isKnownDeepLink(String path) {
  return path.startsWith('/events/') || path.startsWith('/reset-password/');
}

/// Ekstrak laluan (path + query) daripada mana-mana URI deep link.
/// `https://mywap.my/events/5/attend/token` → `/events/5/attend/token`.
String deepLinkPathOf(Uri uri) {
  var path = uri.path;
  if (path.isEmpty) path = '/';
  return uri.hasQuery ? '$path?${uri.query}' : path;
}

/// Mulakan pendengar deep link (Universal Links iOS, App Links Android dan
/// skim tersuai `mywap://`).
///
/// Hanya path yang dikenali ([isKnownDeepLink]) dihalakan dalam app. Link
/// web lain (share preview, daftar, borang, kad, dll.) dibuka dalam pelayar
/// supaya ia tidak jatuh ke /home atau skrin "tidak dijumpai".
///
/// Pulangkan [StreamSubscription] supaya pemanggil boleh membatalkan semasa
/// dispose.
StreamSubscription<Uri> startDeepLinkListener(WidgetRef ref) {
  final appLinks = AppLinks();

  // app_links menghantar pautan cold start melalui stream ini juga.
  return appLinks.uriLinkStream.listen((uri) {
    final path = deepLinkPathOf(uri);
    if (isKnownDeepLink(path)) {
      ref.read(pendingDeepLinkProvider.notifier).state = path;
      return;
    }

    // Link web yang tak dikenali — buka dalam pelayar (elak fallback ke /home).
    if (uri.scheme == 'http' || uri.scheme == 'https') {
      unawaited(
        launchUrl(
          uri,
          mode: LaunchMode.externalApplication,
        ).catchError((_) => false),
      );
    }
  });
}
