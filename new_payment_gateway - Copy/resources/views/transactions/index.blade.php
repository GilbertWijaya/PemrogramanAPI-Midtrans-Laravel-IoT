<!doctype html>
<html>
<head>
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta charset="utf-8"><title>Transaksi</title>
  {{-- <script src="https://cdn.tailwindcss.com"></script> --}}
  @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="p-6 bg-gray-100">
    <div class="max-w-4xl mx-auto">
        <h1 class="text-xl font-bold mb-4">Daftar Transaksi</h1>
        <table class="w-full bg-white rounded shadow">
        <thead>
            <tr class="text-left border-b">
            <th class="p-2">Order ID</th>
            <th class="p-2">Nama</th>
            <th class="p-2">Jumlah</th>
            <th class="p-2">Metode</th>
            <th class="p-2">VA / QR</th>
            <th class="p-2">Status</th>
            <th class="p-2">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @foreach($txs as $t)
            <tr class="border-b">
            <td class="p-2">{{ $t->order_id }}</td>
            <td class="p-2">{{ $t->buyer_name }}</td>
            <td class="p-2">Rp {{ number_format($t->gross_amount,0,',','.') }}</td>
            <td class="p-2">{{ $t->payment_type }} {{ $t->bank ? '(' . $t->bank . ')' : '' }}</td>
            <td class="p-2">
                @if($t->va_number) <div>VA: {{ $t->va_number }}</div> @endif
                @if($t->qris_qr_url) <div>QR: <a href="{{ $t->qris_qr_url }}" target="_blank">Lihat/Scan</a></div> @endif
            </td>
            <td class="p-2">{{ $t->midtrans_status }}</td>
            <td class="p-2">
                <button onclick="sendToIot({{ $t->id }})" class="bg-indigo-600 text-white px-2 py-1 rounded">Kirim ke IoT</button>
                <button onclick="showRaw({{ $t->id }})" class="bg-gray-200 px-2 py-1 rounded">Raw</button>
            </td>
            </tr>
            @endforeach
        </tbody>
        </table>
    </div>

    <script>
    async function sendToIot(id){
    const token = document.querySelector('meta[name="csrf-token"]').content;
    try {
        const res = await fetch('/send-to-iot/' + id, {
        method:'POST',
        headers:{
            'X-CSRF-TOKEN': token,
            'Accept':'application/json'
        }
        });
        const data = await res.json();
        alert(JSON.stringify(data));
    } catch(err) { alert('Gagal kirim ke IoT: ' + err.message); }
    }

    function showRaw(id){
    window.open('/api/iot/transaction/' + id, '_blank');
    }
    </script>
</body>
</html>
