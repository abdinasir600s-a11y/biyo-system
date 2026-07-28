import 'package:flutter/material.dart';
import 'package:webview_flutter/webview_flutter.dart';
  
const String appTitle = 'Sahal Water Delivery';

// Android emulator uses 10.0.2.2 to reach your computer's localhost.
// For a real phone on the same WiFi, run with:
// flutter run --dart-define=BIYO_BASE_URL=http://YOUR_PC_IP/biyo-system/
const String biyoBaseUrl = String.fromEnvironment(
  'BIYO_BASE_URL',
  defaultValue: 'http://10.0.2.2/biyo-system/',
);

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const BiyoWebViewApp());
}

class BiyoWebViewApp extends StatelessWidget {
  const BiyoWebViewApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: appTitle,
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF078E98)),
        useMaterial3: true,
      ),
      home: const BiyoWebViewPage(),
    );
  }
}

class BiyoWebViewPage extends StatefulWidget {
  const BiyoWebViewPage({super.key});

  @override
  State<BiyoWebViewPage> createState() => _BiyoWebViewPageState();
}

class _BiyoWebViewPageState extends State<BiyoWebViewPage> {
  late final WebViewController _controller;
  var _loadingProgress = 0;
  var _hasError = false;

  @override
  void initState() {
    super.initState();
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(Colors.white)
      ..setNavigationDelegate(
        NavigationDelegate(
          onProgress: (progress) {
            if (mounted) setState(() => _loadingProgress = progress);
          },
          onPageStarted: (_) {
            if (mounted) {
              setState(() {
                _hasError = false;
                _loadingProgress = 0;
              });
            }
          },
          onPageFinished: (_) {
            if (mounted) setState(() => _loadingProgress = 100);
          },
          onWebResourceError: (_) {
            if (mounted) setState(() => _hasError = true);
          },
        ),
      )
      ..loadRequest(Uri.parse(biyoBaseUrl));
  }

  Future<bool> _handleBack() async {
    if (await _controller.canGoBack()) {
      await _controller.goBack();
      return false;
    }
    return true;
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        final shouldPop = await _handleBack();
        if (shouldPop && context.mounted) {
          Navigator.of(context).maybePop();
        }
      },
      child: Scaffold(
        body: SafeArea(
          child: Stack(
            children: [
              WebViewWidget(controller: _controller),
              if (_loadingProgress < 100)
                LinearProgressIndicator(
                  value: _loadingProgress / 100,
                  minHeight: 3,
                ),
              if (_hasError) _ConnectionError(onRetry: _controller.reload),
            ],
          ),
        ),
      ),
    );
  }
}

class _ConnectionError extends StatelessWidget {
  const _ConnectionError({required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return ColoredBox(
      color: Colors.white,
      child: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.wifi_off_rounded, size: 46, color: Color(0xFF078E98)),
              const SizedBox(height: 16),
              const Text(
                'Cannot reach the local Biyo System server.',
                textAlign: TextAlign.center,
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: 8),
              const Text(
                'Start XAMPP Apache and MySQL, then make sure the URL is reachable from this device.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              FilledButton(
                onPressed: onRetry,
                child: const Text('Try again'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
