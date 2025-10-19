<!doctype html>
<html>
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta charset="utf-8">
    <title>Midtrans Demo Shop</title>
    <!-- Tailwind CDN (simple demo) -->
    {{-- <script src="https://cdn.tailwindcss.com"></script> --}}
    {{-- @vite('resources/css/app.css') --}}
    @vite(['resources/css/app.css','resources/js/app.js'])
    </head>
    <body class="bg-gray-100 p-6">
    <div class="max-w-4xl mx-auto">
        <h1 class="text-2xl font-bold mb-4">Toko Demo - Midtrans (Sandbox)</h1>

        <div id="products" class="grid grid-cols-3 gap-4 mb-6">
        <!-- contoh produk statis -->
        </div>

        <div class="bg-white p-4 rounded shadow">
        <h2 class="font-semibold">Keranjang</h2>
        <div id="cart-list" class="my-2"></div>

        <div id="checkout-form" class="hidden">
            <input type="text" id="buyer_name" placeholder="Nama Pembeli" class="border p-2 w-full mb-2"/>
            <select id="payment_type" class="border p-2 w-full mb-2">
            <option value="qris">QRIS</option>
            <option value="bank_transfer">Bank Transfer</option>
            </select>
            <select id="bank" class="border p-2 w-full mb-2">
            <option value="bca">BCA</option>
            <option value="bni">BNI</option>
            <option value="bri">BRI</option>
            </select>

            <button id="btnCheckout" class="bg-blue-600 text-white px-4 py-2 rounded">Checkout</button>
        </div>
        </div>

        <div class="mt-4">
        <a href="{{ url('/transactions') }}" class="text-sm text-blue-600">Lihat daftar transaksi</a>
        </div>
    </div>

        <script>
        const PRODUCTS = [
        {id:1, name:'Produk A', price:15000},
        {id:2, name:'Produk B', price:25000},
        {id:3, name:'Produk C', price:10000},
        ];

        function renderProducts(){
        const el = document.getElementById('products');
        el.innerHTML = '';
        PRODUCTS.forEach(p=>{
            const card = document.createElement('div');
            card.className = 'bg-white p-3 rounded shadow';
            card.innerHTML = `
            <h3 class="font-semibold">${p.name}</h3>
            <p>Rp ${p.price}</p>
            <button class="mt-2 bg-green-600 text-white px-2 py-1 rounded add-to-cart" data-id="${p.id}">Tambah ke Keranjang</button>
            `;
            el.appendChild(card);
        });
        }

        function getCart(){ return JSON.parse(localStorage.getItem('cart_demo') || '[]'); }
        function saveCart(c){ localStorage.setItem('cart_demo', JSON.stringify(c)); }

        function renderCart(){
        const c = getCart();
        const el = document.getElementById('cart-list');
        if(c.length===0){ el.innerHTML = '<p class="text-sm text-gray-500">Keranjang kosong</p>'; document.getElementById('checkout-form').classList.add('hidden'); return;}
        let html = '<ul>';
        c.forEach(i=> html += `<li>${i.name} x ${i.quantity} - Rp ${i.price * i.quantity}</li>`);
        html += '</ul>';
        el.innerHTML = html;
        document.getElementById('checkout-form').classList.remove('hidden');
        }

        document.addEventListener('click', function(e){
        if(e.target.classList.contains('add-to-cart')){
            const id = parseInt(e.target.dataset.id);
            const p = PRODUCTS.find(x=>x.id===id);
            let cart = getCart();
            let found = cart.find(x=>x.id===p.id);
            if(found) found.quantity++;
            else cart.push({...p, quantity:1});
            saveCart(cart);
            renderCart();
        }
        });

        document.getElementById('btnCheckout').addEventListener('click', async ()=>{
        const buyer_name = document.getElementById('buyer_name').value.trim();
        if(!buyer_name){ alert('Masukkan nama pembeli'); return;}
        const payment_type = document.getElementById('payment_type').value;
        const bank = document.getElementById('bank').value;
        const items = getCart();
        if(items.length===0){ alert('Keranjang kosong'); return; }

        // kirim ke backend
        const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        try {
            const res = await fetch('/checkout', {
            method:'POST',
            headers: {
                'Content-Type':'application/json',
                'X-CSRF-TOKEN': token
            },
            body: JSON.stringify({ buyer_name, items, payment_type, bank })
            });
            const data = await res.json();
            if(!res.ok) throw new Error(data.message || 'Error checkout');
            console.log('response', data);
            // simpan order_id atau tampilkan hasil pembayaran
            alert('Transaksi dibuat. Order ID: ' + data.transaction.order_id + '\nPeriksa halaman transaksi untuk detail.');
            // kosongkan cart
            localStorage.removeItem('cart_demo');
            renderCart();
        } catch(err) {
            alert('Gagal checkout: ' + err.message);
        }
        });

        document.addEventListener('DOMContentLoaded', ()=>{
        renderProducts();
        renderCart();
        });
        </script>
</body>
</html>
