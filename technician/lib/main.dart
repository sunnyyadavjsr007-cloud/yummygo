import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:provider/provider.dart';
import 'core/api.dart';
import 'firebase_options.dart';
import 'realtime_jobs.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';
import 'screens/yummygo_splash.dart';
import 'session.dart';
import 'theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  if (Firebase.apps.isEmpty) {
    await Firebase.initializeApp(options: DefaultFirebaseOptions.currentPlatform);
  }
  await Api.init();
  runApp(
    MultiProvider(
      providers: [
        ChangeNotifierProvider(create: (_) => Session()..restore()),
        ChangeNotifierProvider(create: (_) => RealtimeJobsController()),
      ],
      child: const TechnicianApp(),
    ),
  );
}

class TechnicianApp extends StatelessWidget {
  const TechnicianApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'YummyGo Pro',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        useMaterial3: true,
        colorScheme: ColorScheme.fromSeed(seedColor: Brand.primary),
        scaffoldBackgroundColor: Colors.white,
        textTheme: GoogleFonts.poppinsTextTheme(),
      ),
      home: Consumer<Session>(
        builder: (_, s, _) {
          if (s.loading) {
            return const YummyGoSplash();
          }
          return s.signedIn ? const HomeShell() : const LoginScreen();
        },
      ),
    );
  }
}
