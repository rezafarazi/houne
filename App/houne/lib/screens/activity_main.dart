import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:path_provider/path_provider.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:open_filex/open_filex.dart';

import '../widget/AdBanner.dart';

/// یک آیتم در تاریخچه‌ی دانلودها
class DownloadHistoryItem {
  final String filename;
  final String path;
  final String url;
  final DateTime date;

  DownloadHistoryItem({
    required this.filename,
    required this.path,
    required this.url,
    required this.date,
  });

  Map<String, dynamic> toJson() => {
    'filename': filename,
    'path': path,
    'url': url,
    'date': date.toIso8601String(),
  };

  factory DownloadHistoryItem.fromJson(Map<String, dynamic> json) =>
      DownloadHistoryItem(
        filename: json['filename'] as String,
        path: json['path'] as String,
        url: json['url'] as String,
        date: DateTime.parse(json['date'] as String),
      );
}

class activity_main extends StatefulWidget {
  @override
  State<StatefulWidget> createState() => activity_main_state();
}

class activity_main_state extends State<activity_main> {
  final TextEditingController _urlController = TextEditingController();
  bool _isLoading = false;

  // 0.0 تا 1.0 ، وقتی سرور content-length نفرسته null می‌مونه (نامشخص)
  double? _progress;

  static const String _historyKey = 'download_history';
  List<DownloadHistoryItem> _history = [];

  static const String baseUrl = 'https://houne.ir';

  @override
  void initState() {
    super.initState();
    _loadHistory();
  }

  // ---------------------- تاریخچه ----------------------

  Future<void> _loadHistory() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getStringList(_historyKey) ?? [];
    setState(() {
      _history = raw
          .map((e) => DownloadHistoryItem.fromJson(
          jsonDecode(e) as Map<String, dynamic>))
          .toList()
        ..sort((a, b) => b.date.compareTo(a.date));
    });
  }

  Future<void> _addToHistory(DownloadHistoryItem item) async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getStringList(_historyKey) ?? [];
    raw.add(jsonEncode(item.toJson()));
    await prefs.setStringList(_historyKey, raw);
    setState(() {
      _history.insert(0, item);
    });
  }

  Future<void> _removeHistoryItem(int index) async {
    final removed = _history[index];
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getStringList(_historyKey) ?? [];
    raw.removeWhere((e) {
      final decoded = jsonDecode(e) as Map<String, dynamic>;
      return decoded['path'] == removed.path && decoded['date'] == removed.date.toIso8601String();
    });
    await prefs.setStringList(_historyKey, raw);
    setState(() => _history.removeAt(index));
  }

  // ---------------------- دانلود ----------------------

  Future<void> _download() async {
    final url = _urlController.text.trim();
    if (url.isEmpty) {
      _showMessage('لطفاً لینک را وارد کنید');
      return;
    }

    setState(() {
      _isLoading = true;
      _progress = null;
    });

    try {
      if (Platform.isAndroid) {
        await Permission.storage.request();
      }

      final request = http.Request('POST', Uri.parse('$baseUrl/download.php'));
      request.bodyFields = {'url': url};

      final streamedResponse =
      await request.send().timeout(const Duration(seconds: 120));

      debugPrint('Download: status=${streamedResponse.statusCode}');
      debugPrint('Download: headers=${streamedResponse.headers}');

      final contentType = streamedResponse.headers['content-type'] ?? '';
      final disposition = streamedResponse.headers['content-disposition'] ?? '';
      final contentLength = streamedResponse.contentLength ?? 0;

      final looksLikeFile = streamedResponse.statusCode == 200 &&
          (contentType.contains('octet-stream') ||
              contentType.contains('video') ||
              disposition.contains('attachment'));

      if (!looksLikeFile) {
        final bodyBytes = await streamedResponse.stream.toBytes();
        final preview = utf8.decode(bodyBytes, allowMalformed: true);
        final shortPreview =
        preview.length > 300 ? preview.substring(0, 300) : preview;
        debugPrint('Download failed, response preview: $shortPreview');
        _showMessage('خطا در دریافت فایل. لطفاً دوباره امتحان کنید.');
        return;
      }

      // خواندن استریم به‌صورت تکه‌تکه تا بشه درصد پیشرفت رو محاسبه کرد
      final builder = BytesBuilder(copy: false);
      int received = 0;

      await for (final chunk in streamedResponse.stream) {
        builder.add(chunk);
        received += chunk.length;
        if (contentLength > 0) {
          setState(() => _progress = received / contentLength);
        }
      }

      final bytes = builder.takeBytes();

      Directory? dir;
      if (Platform.isAndroid) {
        dir = Directory('/storage/emulated/0/Download');
        if (!await dir.exists()) {
          dir = await getExternalStorageDirectory();
        }
      } else {
        dir = await getApplicationDocumentsDirectory();
      }

      String filename = 'reel_${DateTime.now().millisecondsSinceEpoch}.mp4';
      final match = RegExp(r'filename="([^"]+)"').firstMatch(disposition);
      if (match != null) filename = match.group(1)!;

      final file = File('${dir!.path}/$filename');
      await file.writeAsBytes(bytes);

      debugPrint('Download saved at: ${file.path}');

      await _addToHistory(DownloadHistoryItem(
        filename: filename,
        path: file.path,
        url: url,
        date: DateTime.now(),
      ));

      _showMessage('فایل دانلود شد: $filename');
    } catch (e) {
      debugPrint('Download exception: $e');
      _showMessage('خطا: $e');
    } finally {
      if (mounted) {
        setState(() {
          _isLoading = false;
          _progress = null;
        });
      }
    }
  }

  // ---------------------- باز کردن فایل / فولدر ----------------------

  Future<void> _openFile(String path) async {
    final result = await OpenFilex.open(path);
    if (result.type != ResultType.done) {
      _showMessage('امکان باز کردن فایل نبود: ${result.message}');
    }
  }

  Future<void> _openDownloadsFolder() async {
    try {
      Directory dir;
      if (Platform.isAndroid) {
        dir = Directory('/storage/emulated/0/Download');
        if (!await dir.exists()) {
          dir = (await getExternalStorageDirectory())!;
        }
      } else {
        dir = await getApplicationDocumentsDirectory();
      }
      final result = await OpenFilex.open(dir.path);
      if (result.type != ResultType.done) {
        // خیلی از گوشی‌ها اجازه‌ی باز کردن مستقیم یک "پوشه" رو نمی‌دن،
        // چون کاری غیراستاندارده و بستگی به فایل‌منیجر نصب‌شده داره.
        _showMessage(
            'نتونستم فولدر رو مستقیم باز کنم. از فایل‌منیجر گوشی، مسیر Download رو باز کن.');
      }
    } catch (e) {
      _showMessage(
          'نتونستم فولدر رو مستقیم باز کنم. از فایل‌منیجر گوشی، مسیر Download رو باز کن.');
    }
  }

  void _showMessage(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  String _formatDate(DateTime d) {
    return '${d.year}/${d.month.toString().padLeft(2, '0')}/${d.day.toString().padLeft(2, '0')}  '
        '${d.hour.toString().padLeft(2, '0')}:${d.minute.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: const Color(0xFFF4F9FF),
        body: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 32),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                AdBanner(),
                const SizedBox(height: 24),
                const Text(
                  'دانلود ریلز اینستاگرام',
                  textAlign: TextAlign.center,
                  style: TextStyle(
                    fontSize: 24,
                    fontWeight: FontWeight.w900,
                    color: Color(0xFF0F172A),
                  ),
                ),
                const SizedBox(height: 12),
                const Text(
                  'لینک ریلز اینستاگرام را وارد کنید و فایل را دریافت کنید.',
                  textAlign: TextAlign.center,
                  style: TextStyle(fontSize: 14, color: Color(0xFF5B6472)),
                ),
                const SizedBox(height: 24),
                Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(24),
                    border: Border.all(color: const Color(0xFFDBE8FF)),
                    boxShadow: [
                      BoxShadow(
                        color: const Color(0xFF2F6FE6).withOpacity(0.12),
                        blurRadius: 30,
                        offset: const Offset(0, 12),
                      ),
                    ],
                  ),
                  child: Column(
                    children: [
                      TextField(
                        controller: _urlController,
                        textAlign: TextAlign.left,
                        decoration: InputDecoration(
                          hintText: 'لینک ریلز را اینجا وارد کنید',
                          filled: true,
                          fillColor: const Color(0xFFF4F8FF),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(14),
                            borderSide: BorderSide.none,
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),

                      // نوار پیشرفت دانلود
                      if (_isLoading) ...[
                        ClipRRect(
                          borderRadius: BorderRadius.circular(8),
                          child: LinearProgressIndicator(
                            value: _progress,
                            minHeight: 8,
                            backgroundColor: const Color(0xFFE2ECFF),
                            valueColor: const AlwaysStoppedAnimation<Color>(
                                Color(0xFF1F54B8)),
                          ),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          _progress != null
                              ? '${(_progress! * 100).toStringAsFixed(0)}٪ دانلود شد'
                              : 'در حال دریافت فایل...',
                          style: const TextStyle(
                              fontSize: 12, color: Color(0xFF5B6472)),
                        ),
                        const SizedBox(height: 12),
                      ],

                      SizedBox(
                        width: double.infinity,
                        child: ElevatedButton(
                          onPressed: _isLoading ? null : _download,
                          style: ElevatedButton.styleFrom(
                            backgroundColor: const Color(0xFF1F54B8),
                            padding: const EdgeInsets.symmetric(vertical: 16),
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(14),
                            ),
                          ),
                          child: _isLoading
                              ? const SizedBox(
                            width: 20,
                            height: 20,
                            child: CircularProgressIndicator(
                              color: Colors.white,
                              strokeWidth: 2,
                            ),
                          )
                              : const Text(
                            'دانلود فایل',
                            style: TextStyle(
                                color: Colors.white,
                                fontSize: 16,
                                fontWeight: FontWeight.bold),
                          ),
                        ),
                      ),
                      const SizedBox(height: 10),
                      SizedBox(
                        width: double.infinity,
                        child: OutlinedButton.icon(
                          onPressed: _openDownloadsFolder,
                          icon: const Icon(Icons.folder_open,
                              color: Color(0xFF1F54B8)),
                          label: const Text(
                            'باز کردن فولدر دانلودها',
                            style: TextStyle(color: Color(0xFF1F54B8)),
                          ),
                          style: OutlinedButton.styleFrom(
                            side: const BorderSide(color: Color(0xFF1F54B8)),
                            padding:
                            const EdgeInsets.symmetric(vertical: 14),
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(14),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                Wrap(
                  spacing: 8,
                  children: const [
                    Chip(label: Text('اینستاگرام')),
                  ],
                ),

                // ---------------------- تاریخچه دانلودها ----------------------
                if (_history.isNotEmpty) ...[
                  const SizedBox(height: 28),
                  Align(
                    alignment: Alignment.centerRight,
                    child: Text(
                      'دانلودهای اخیر',
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.bold,
                        color: Color(0xFF0F172A),
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  ListView.separated(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: _history.length,
                    separatorBuilder: (_, __) => const SizedBox(height: 8),
                    itemBuilder: (context, index) {
                      final item = _history[index];
                      return Container(
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: const Color(0xFFDBE8FF)),
                        ),
                        child: ListTile(
                          leading: const Icon(Icons.video_file,
                              color: Color(0xFF1F54B8)),
                          title: Text(
                            item.filename,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.right,
                          ),
                          subtitle: Text(
                            _formatDate(item.date),
                            textAlign: TextAlign.right,
                            style: const TextStyle(
                                fontSize: 11, color: Color(0xFF9AA5B4)),
                          ),
                          onTap: () => _openFile(item.path),
                          trailing: IconButton(
                            icon: const Icon(Icons.delete_outline,
                                color: Color(0xFFB0B8C4)),
                            onPressed: () => _removeHistoryItem(index),
                          ),
                        ),
                      );
                    },
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }

  @override
  void dispose() {
    _urlController.dispose();
    super.dispose();
  }
}