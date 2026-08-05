import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:url_launcher/url_launcher.dart';

class AdBanner extends StatefulWidget {
  const AdBanner({super.key});

  @override
  State<AdBanner> createState() => _AdBannerState();
}

class _AdBannerState extends State<AdBanner> {
  static const String baseUrl = 'https://hoonix.ir';
  static const String bannerUrl = '$baseUrl/Ads/banner.jpg';
  static const String linkUrl = '$baseUrl/Ads/link.txt';

  String? _adLink;
  bool _hasBanner = false;
  bool _isLoading = true;
  String? _debugError;

  @override
  void initState() {
    super.initState();
    _loadAd();
  }

  Future<void> _loadAd() async {
    try {
      final response = await http
          .get(Uri.parse(linkUrl))
          .timeout(const Duration(seconds: 10));

      debugPrint('AdBanner: status=${response.statusCode} body="${response.body}"');

      if (response.statusCode == 200 && response.body.trim().isNotEmpty) {
        setState(() {
          _adLink = response.body.trim();
          _hasBanner = true;
        });
      } else {
        setState(() => _debugError = 'status: ${response.statusCode}');
      }
    } catch (e) {
      debugPrint('AdBanner error: $e');
      setState(() => _debugError = e.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _openLink() async {
    if (_adLink == null) {
      debugPrint('AdBanner tap: _adLink is null');
      return;
    }

    debugPrint('AdBanner tap: trying to open "$_adLink"');

    final uri = Uri.tryParse(_adLink!);
    if (uri == null) {
      debugPrint('AdBanner tap: could not parse URI');
      return;
    }

    try {
      final launched = await launchUrl(uri, mode: LaunchMode.externalApplication);
      debugPrint('AdBanner tap: launched=$launched');
      if (!launched) {
        _showFallbackMessage();
      }
    } catch (e) {
      debugPrint('AdBanner tap error: $e');
      _showFallbackMessage();
    }
  }

  void _showFallbackMessage() {
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('امکان باز کردن لینک وجود ندارد')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    // موقتاً برای دیباگ - بعد از حل مشکل این بخش رو حذف کن
    if (_isLoading) {
      return const SizedBox(height: 60, child: Center(child: CircularProgressIndicator(strokeWidth: 2)));
    }
    if (!_hasBanner) {
      return Padding(
        padding: const EdgeInsets.all(8),
        child: Text('بنر لود نشد: $_debugError', style: const TextStyle(color: Colors.red, fontSize: 11)),
      );
    }

    return GestureDetector(
      onTap: _openLink,
      child: Container(
        width: double.infinity,
        margin: const EdgeInsets.only(bottom: 12),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(16),
          boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.08), blurRadius: 12, offset: const Offset(0, 6))],
        ),
        clipBehavior: Clip.antiAlias,
        child: Image.network(
          bannerUrl,
          fit: BoxFit.cover,
          loadingBuilder: (context, child, progress) {
            if (progress == null) return child;
            return const SizedBox(height: 90, child: Center(child: CircularProgressIndicator(strokeWidth: 2)));
          },
          errorBuilder: (context, error, stackTrace) {
            debugPrint('Banner image error: $error');
            return Padding(
              padding: const EdgeInsets.all(8),
              child: Text('عکس بنر لود نشد', style: const TextStyle(color: Colors.red, fontSize: 11)),
            );
          },
        ),
      ),
    );
  }
}