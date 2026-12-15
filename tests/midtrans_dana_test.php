<?php

declare(strict_types=1);

namespace Midtrans {
    /** Stub HTTP yang memang disediakan oleh midtrans-php untuk pengujian. */
    class MT_Tests
    {
        public static $stubHttp = true;
        public static $stubHttpResponse;
        public static $lastHttpRequest;
    }
}

namespace {
    function env_or($nama, $bawaan = null)
    {
        $value = getenv($nama);
        return ($value === false || $value === '') ? $bawaan : $value;
    }

    putenv('MIDTRANS_SERVER_KEY=SB-Mid-server-test');
    putenv('MIDTRANS_CLIENT_KEY=SB-Mid-client-test');
    define('BASE_URL', 'https://shop.example');

    require dirname(__DIR__) . '/includes/pesanan_helpers.php';
    require dirname(__DIR__) . '/includes/midtrans.php';

    function buatPembayaranDana(): PDO
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('CREATE TABLE pesanan (id INTEGER PRIMARY KEY, status TEXT, jenis_pesanan TEXT)');
        $pdo->exec('CREATE TABLE pembayaran (
            id INTEGER PRIMARY KEY,
            pesanan_id INTEGER,
            order_id_midtrans TEXT,
            jumlah_bayar TEXT,
            status_pembayaran TEXT,
            metode_pembayaran TEXT,
            waktu_bayar TEXT,
            raw_notification TEXT
        )');
        $pdo->exec("INSERT INTO pesanan VALUES (1, 'menunggu_pembayaran', 'custom')");

        $notifikasiPending = json_encode([
            'order_id' => 'DANA-REPRO-001',
            'transaction_id' => 'trx-dana-123',
            'transaction_status' => 'pending',
            'payment_type' => 'dana',
            'gross_amount' => '20000.00',
        ]);
        $stmt = $pdo->prepare(
            "INSERT INTO pembayaran VALUES (1, 1, 'DANA-REPRO-001', '20000.00', 'pending', 'dana', NULL, ?)"
        );
        $stmt->execute([$notifikasiPending]);

        return $pdo;
    }

    function payloadSnap(): array
    {
        return [
            'transaction_details' => [
                'order_id' => 'DANA-REPRO-001',
                'gross_amount' => 20000,
            ],
            'callbacks' => [
                'finish' => BASE_URL . '/payment/selesai.php',
            ],
        ];
    }

    $tests = [];

    $tests['Snap mengirim URL webhook aplikasi ke Midtrans'] = function (): void {
        \Midtrans\MT_Tests::$stubHttpResponse = json_encode(['token' => 'snap-token-test']);
        $hasil = midtrans_buat_snap_token(payloadSnap());
        assert($hasil['sukses'] === true);
        // Simulasikan lebih dari satu pemanggilan dalam request PHP yang sama.
        midtrans_buat_snap_token(payloadSnap());

        $headers = \Midtrans\MT_Tests::$lastHttpRequest['curl'][CURLOPT_HTTPHEADER];
        $headerWebhook = array_values(array_filter(
            $headers,
            fn ($header) => str_starts_with($header, 'X-Override-Notification:')
        ));
        assert($headerWebhook === ['X-Override-Notification: https://shop.example/payment/callback.php']);
    };

    $tests['Snap DANA memakai callback khusus dengan order_id'] = function (): void {
        \Midtrans\MT_Tests::$stubHttpResponse = json_encode(['token' => 'snap-token-test']);
        $hasil = midtrans_buat_snap_token(payloadSnap());
        assert($hasil['sukses'] === true);

        $payload = \Midtrans\MT_Tests::$lastHttpRequest['data_hash'];
        assert(($payload['dana']['callback_url'] ?? null)
            === 'https://shop.example/payment/selesai.php?order_id=DANA-REPRO-001');
    };

    $tests['Sinkronisasi DANA memakai transaction_id dan menerapkan settlement'] = function (): void {
        $pdo = buatPembayaranDana();
        \Midtrans\MT_Tests::$stubHttpResponse = json_encode([
            'status_code' => '200',
            'order_id' => 'DANA-REPRO-001',
            'transaction_id' => 'trx-dana-123',
            'transaction_status' => 'settlement',
            'payment_type' => 'dana',
            'fraud_status' => 'accept',
            'gross_amount' => '20000.00',
            'transaction_time' => '2026-12-16 04:00:00',
        ]);

        $status = midtrans_sinkronkan_status($pdo, 'DANA-REPRO-001');
        $url = \Midtrans\MT_Tests::$lastHttpRequest['url'];
        assert(str_ends_with($url, '/v2/trx-dana-123/status'));
        assert($status === 'diproses');

        $state = $pdo->query(
            'SELECT p.status AS status_pesanan, b.status_pembayaran, b.metode_pembayaran
             FROM pesanan p JOIN pembayaran b ON b.pesanan_id = p.id WHERE p.id = 1'
        )->fetch();
        assert($state['status_pesanan'] === 'diproses');
        assert($state['status_pembayaran'] === 'settlement');
        assert($state['metode_pembayaran'] === 'dana');
    };

    // Jangan andalkan assert.active php.ini: setiap assertion harus selalu benar-benar berjalan.
    ini_set('zend.assertions', '1');
    ini_set('assert.exception', '1');

    $gagal = 0;
    foreach ($tests as $nama => $test) {
        try {
            $test();
            echo "[PASS] $nama\n";
        } catch (Throwable $e) {
            $gagal++;
            echo "[FAIL] $nama\n  ", $e->getMessage(), "\n";
        }
    }

    echo count($tests) - $gagal, '/', count($tests), " pengujian lulus\n";
    exit($gagal === 0 ? 0 : 1);
}
