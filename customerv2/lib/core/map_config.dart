/// Google Maps Platform key used for map tiles (native SDK) and the Geocoding / Places / Directions REST calls.
class MapConfig {
  static const String googleKey = String.fromEnvironment(
    'GOOGLE_MAPS_API_KEY',
    defaultValue: 'AIzaSyDY9R-N8xYPFbH0DuAHcAM4AIIroMbyC4k',
  );
}
