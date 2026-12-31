import 'package:albahar_customer/core/config/app_config.dart';
import 'package:flutter_test/flutter_test.dart';

String _authUrl(String api) => AppConfig(
  flavor: Flavor.prod,
  apiBaseUrl: api,
  reverbAppKey: 'k',
  reverbHost: 'shop.test',
  reverbPort: 443,
  reverbUseTls: true,
  pushEnabled: false,
  mapTileUrlTemplate: '',
).broadcastingAuthUrl;

void main() {
  test('a phone build asks the full address', () {
    expect(_authUrl('https://shop.test/api/v1'), 'https://shop.test/api/v1/broadcasting/auth');
  });

  // The HTTP client puts `/api/v1` before an address without a host, so naming it here again asked for /api/v1/api/v1/broadcasting/auth.
  test('the web build, whose API is a path, leaves that path to the HTTP client', () {
    expect(_authUrl('/api/v1'), '/broadcasting/auth');
  });
}
