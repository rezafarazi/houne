import 'package:flutter/material.dart';
import 'package:houne/screens/activity_splash.dart';

void main() {
  runApp(const HouneApp());
}

class HouneApp extends StatelessWidget {
  const HouneApp({super.key});
  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Houne',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: .fromSeed(seedColor: Colors.blueAccent),
        fontFamily: 'Vazirmatn',
    ),
      home: activity_splash(),
    );
  }
}
