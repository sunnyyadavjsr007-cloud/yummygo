import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/foundation.dart';

class DefaultFirebaseOptions {
  static FirebaseOptions get currentPlatform {
    switch (defaultTargetPlatform) {
      case TargetPlatform.android:
        return android;
      case TargetPlatform.iOS:
        return ios;
      case TargetPlatform.macOS:
      case TargetPlatform.windows:
      case TargetPlatform.linux:
      case TargetPlatform.fuchsia:
        return web;
    }
  }

  static const FirebaseOptions web = FirebaseOptions(
    apiKey: 'AIzaSyBCOEFS-8nL9bUtwvh4xvxoe_mjjffxY5E',
    authDomain: 'yummygo-food-grocery.firebaseapp.com',
    projectId: 'yummygo-food-grocery',
    storageBucket: 'yummygo-food-grocery.firebasestorage.app',
    messagingSenderId: '538046351968',
    appId: '1:538046351968:web:08a914a7eef75b32d25105',
    measurementId: 'G-D032MP3ZP4',
  );

  static const FirebaseOptions android = FirebaseOptions(
    apiKey: 'AIzaSyD4N47ZvXQg9QbXpgf9Cek48pU1OuVDO8Y',
    authDomain: 'yummygo-food-grocery.firebaseapp.com',
    projectId: 'yummygo-food-grocery',
    storageBucket: 'yummygo-food-grocery.firebasestorage.app',
    messagingSenderId: '538046351968',
    appId: '1:538046351968:android:44dc29a4b129c5e0d25105',
  );

  static const FirebaseOptions ios = FirebaseOptions(
    apiKey: 'AIzaSyAmLGAn7rBEB02d-k3TFz71i7UQzmIPhwU',
    appId: '1:435753341002:ios:1f04a9fb55e902ec0816b3',
    messagingSenderId: '435753341002',
    projectId: 'renjo-technology-d0684',
    storageBucket: 'renjo-technology-d0684.firebasestorage.app',
    iosBundleId: 'com.yummygo.driver',
    databaseURL: 'https://renjo-technology-d0684-default-rtdb.firebaseio.com',
  );
}
 