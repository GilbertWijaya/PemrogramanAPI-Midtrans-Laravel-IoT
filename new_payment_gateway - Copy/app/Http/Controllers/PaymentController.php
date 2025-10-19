<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use Midtrans\Config;
use Midtrans\CoreApi;
use Illuminate\Support\Str;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function __construct()
    {
        // inisialisasi Midtrans Config
        Config::$serverKey = config('midtrans.server_key');
        Config::$clientKey = config('midtrans.client_key');
        Config::$isProduction = filter_var(config('midtrans.is_production'), FILTER_VALIDATE_BOOLEAN);
        // optional: enable sanitization & 3ds if needed
        Config::$isSanitized = true;
        Config::$is3ds = false;
    }

    // API endpoint untuk checkout dari frontend
    public function checkout(Request $request)
    {
        // Validasi sederhana
        $request->validate([
            'buyer_name'=>'required|string',
            'items'=>'required|array',
            'payment_type'=>'required|string', // 'qris' atau 'bank_transfer'
            'bank'=>'nullable|string' // jika bank_transfer
        ]);

        $items = $request->items;
        $gross_amount = 0;
        $item_details = [];
        foreach ($items as $it) {
            $price = intval($it['price']);
            $qty = intval($it['quantity'] ?? 1);
            $gross_amount += $price * $qty;
            $item_details[] = [
                'id' => $it['id'] ?? Str::random(6),
                'price' => $price,
                'quantity' => $qty,
                'name' => $it['name'] ?? 'Item'
            ];
        }

        // buat order id unik
        $orderId = 'ORDER-' . time() . '-' . rand(1000,9999);

        // simpan record awal
        $tx = Transaction::create([
            'order_id' => $orderId,
            'buyer_name' => $request->buyer_name,
            'gross_amount' => $gross_amount,
            'payment_type' => $request->payment_type,
            'bank' => $request->bank,
            'item_details' => $item_details,
            'midtrans_status' => 'pending'
        ]);

        // siapkan payload Charge API CoreApi
        $params = [
            'payment_type' => $request->payment_type,
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $gross_amount,
            ],
            'item_details' => $item_details,
            'customer_details' => [
                'first_name' => $request->buyer_name,
            ],
        ];

        if ($request->payment_type === 'bank_transfer') {
            // contoh bank BCA/BRI/BNI
            $bank = strtolower($request->bank ?? 'bca');
            $params['payment_type'] = 'bank_transfer';
            $params['bank_transfer'] = [
                'bank' => $bank
            ];
        } elseif ($request->payment_type === 'qris') {
            // Untuk QRIS: minimal payment_type qris + qris object bisa diberikan
            $params['payment_type'] = 'qris';
            // beberapa acquirer dapat ditentukan via 'qris' key; untuk sandbox cukup request qris
            $params['qris'] = new \stdClass(); // bisa kosong
        }

        try {
            $core = new CoreApi();
            $response = $core->charge($params); // memanggil CoreApi charge()
            // simpan response ke DB
            $tx->midtrans_response = json_encode($response);
            // simpan status & details tergantung payment type
            $tx->midtrans_status = $response->status_code ?? ($response->status_message ?? 'pending');

            if ($request->payment_type === 'bank_transfer') {
                // struktur response untuk bank transfer: va_numbers / permata_va / va_number
                if (isset($response->va_numbers) && count($response->va_numbers) > 0) {
                    $tx->va_number = $response->va_numbers[0]->va_number ?? null;
                } elseif (isset($response->permata_va_number)) {
                    $tx->va_number = $response->permata_va_number;
                } elseif (isset($response->va_number)) {
                    $tx->va_number = $response->va_number;
                }
            } elseif ($request->payment_type === 'qris') {
                // untuk QRIS, Midtrans biasanya mengembalikan url/qr_string
                if (isset($response->qr_code) && isset($response->qr_code->qr_string)) {
                    $tx->qris_qr_url = $response->qr_code->qr_string;
                } elseif (isset($response->qr_codes) && isset($response->qr_codes->qr_image_url)) {
                    $tx->qris_qr_url = $response->qr_codes->qr_image_url;
                } elseif (isset($response->actions) && is_array($response->actions)) {
                    // fallback: cari action yang berupa qr_image
                    foreach ($response->actions as $a) {
                        if (isset($a->name) && strpos(strtolower($a->name),'qr') !== false) {
                            $tx->qris_qr_url = $a->url;
                            break;
                        }
                    }
                }
            }

            $tx->save();

            // kembalikan response ke frontend
            return response()->json([
                'success'=>true,
                'transaction'=>$tx,
                'midtrans_response'=>$response
            ]);
        } catch (\Exception $e) {
            // catat error dan kembalikan
            $tx->midtrans_response = json_encode(['error'=>$e->getMessage()]);
            $tx->midtrans_status = 'error';
            $tx->save();
            return response()->json(['success'=>false,'message'=>$e->getMessage()], 500);
        }
    }

    // tampilkan list transaksi (bisa untuk admin)
    public function list()
    {
        $txs = Transaction::orderBy('created_at','desc')->get();
        return view('transactions.index', compact('txs'));
    }

    // endpoint untuk mengirim data transaksi ke IoT (push)
    public function sendToIot(Request $request, $id)
    {
        $tx = Transaction::findOrFail($id);
        $iotUrl = env('MIDTRANS_IOT_ENDPOINT');
        if (!$iotUrl) {
            return response()->json(['success'=>false,'message'=>'IoT endpoint belum di konfigurasi di .env (MIDTRANS_IOT_ENDPOINT)'], 400);
        }

        $client = new Client();
        try {
            $res = $client->post($iotUrl, [
                'json' => [
                    'order_id'=>$tx->order_id,
                    'buyer_name'=>$tx->buyer_name,
                    'gross_amount'=>$tx->gross_amount,
                    'payment_type'=>$tx->payment_type,
                    'bank'=>$tx->bank,
                    'va_number'=>$tx->va_number,
                    'qris_qr'=>$tx->qris_qr_url,
                    'item_details'=>$tx->item_details,
                    'status'=>$tx->midtrans_status
                ],
                'timeout' => 5
            ]);

            return response()->json(['success'=>true,'iot_status'=>$res->getStatusCode(), 'body'=>$res->getBody()->getContents()]);
        } catch (\Exception $e) {
            return response()->json(['success'=>false,'message'=>'Gagal kirim ke IoT: '.$e->getMessage()], 500);
        }
    }

    // optional: API untuk IoT ambil data transaksi
    public function apiGetForIot($id)
    {
        $tx = Transaction::findOrFail($id);
        return response()->json($tx);
    }

    public function midtransCallback(Request $request)
    {
        // Ambil data dari notifikasi Midtrans
        $notif = $request->all();
        Log::info('Midtrans Callback Diterima', $notif);

        $orderId = $notif['order_id'] ?? null;
        $status = $notif['transaction_status'] ?? null;
        $paymentType = $notif['payment_type'] ?? null;
        $grossAmount = $notif['gross_amount'] ?? null;

        // Validasi keamanan: signature_key
        $signatureKey = $notif['signature_key'] ?? '';
        $serverKey = config('midtrans.server_key');
        $expectedSignature = hash('sha512', $orderId . $notif['status_code'] . $grossAmount . $serverKey);

        if ($signatureKey !== $expectedSignature) {
            Log::warning('Signature tidak valid pada callback');
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        // Temukan transaksi di database
        $tx = Transaction::where('order_id', $orderId)->first();
        if (!$tx) {
            Log::warning('Transaksi tidak ditemukan untuk callback', ['order_id' => $orderId]);
            return response()->json(['success' => false, 'message' => 'Transaction not found'], 404);
        }

        // Update status transaksi
        $tx->midtrans_status = $status;
        $tx->save();

        // Kirim data ringkas ke IoT endpoint
        $iotUrl = env('MIDTRANS_IOT_ENDPOINT');
        if ($iotUrl) {
            try {
                $client = new \GuzzleHttp\Client();
                $response = $client->post($iotUrl, [
                    'json' => [
                        'order_id' => $tx->order_id,
                        'buyer_name' => $tx->buyer_name,
                        'payment_type' => $tx->payment_type,
                        'status' => $status,
                        'gross_amount' => $tx->gross_amount
                    ],
                    'timeout' => 5
                ]);

                Log::info('Callback dikirim ke IoT', [
                    'iot_status' => $response->getStatusCode(),
                    'iot_body' => $response->getBody()->getContents()
                ]);
            } catch (\Exception $e) {
                Log::error('Gagal kirim ke IoT dari callback', ['error' => $e->getMessage()]);
            }
        } else {
            Log::warning('MIDTRANS_IOT_ENDPOINT belum diset di .env');
        }

        return response()->json(['success' => true, 'message' => 'Callback processed']);
    }


}
