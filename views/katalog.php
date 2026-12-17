<?php
declare(strict_types=1);
use App\Entity\DigitalProduct;
use App\Entity\PhysicalProduct;
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

//inisialisasi state keranjang dan status transaksi kasir aktif
$_SESSION['cart'] ??= [];
$_SESSION['cashier_items'] ??= [];
$hasActiveCashier = $_SESSION['cashier_items'] !== [];

//sinkronisasi data keranjang dari request POST / AJAX ke session agar tetap persisten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['session_cart_sync'])) {
    $rawCart = $_POST['cart_data'] ?? '[]';
    $decodedCart = is_string($rawCart) ? json_decode($rawCart, true) : [];

    if (is_array($decodedCart)) {
        $cleanCart = [];
        foreach ($decodedCart as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            $qty = (int) ($row['qty'] ?? 0);
            if ($sku === '' || $qty <= 0) {
                continue;
            }
            $cleanCart[] = [
                'sku' => $sku,
                'name' => (string) ($row['name'] ?? $sku),
                'price' => max(0, (int) ($row['price'] ?? 0)),
                'qty' => $qty,
                'maxStock' => isset($row['maxStock']) && $row['maxStock'] !== null ? max(0, (int) $row['maxStock']) : null,
                'selected' => (bool) ($row['selected'] ?? true),
            ];
        }
        $_SESSION['cart'] = $cleanCart;
    }

    //kembalikan respons JSON lalu hentikan eksekusi jika dipanggil via AJAX
    if (isset($_POST['ajax']) && (string) $_POST['ajax'] === '1') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'cart' => $_SESSION['cart']]);
        exit;
    }
}

//petakan daftar produk katalog berdasarkan SKU untuk lookup dan validasi cepat
$productMap = [];
foreach ($products as $product) {
    $productMap[$product->getSku()] = $product;
}

//normalisasi isi keranjang awal terhadap ketersediaan produk & stok fisik terbaru
$initialCart = [];
foreach ($_SESSION['cart'] as $row) {
    if (!is_array($row)) {
        continue;
    }
    $sku = trim((string) ($row['sku'] ?? ''));
    $qty = (int) ($row['qty'] ?? 0);
    if ($sku === '' || $qty <= 0 || !isset($productMap[$sku])) {
        continue;
    }

    $product = $productMap[$sku];
    $maxStock = $product instanceof PhysicalProduct ? max(0, $product->getStock()) : null;

    if ($maxStock !== null && $maxStock <= 0) {
        continue;
    }

    if ($maxStock !== null) {
        $qty = min($qty, $maxStock);
    }

    $initialCart[] = [
        'sku' => $product->getSku(),
        'name' => $product->getName(),
        'price' => max(0, $product->getPrice()),
        'qty' => $qty,
        'maxStock' => $maxStock,
        'selected' => (bool) ($row['selected'] ?? true),
    ];
}
$_SESSION['cart'] = $initialCart;
?>

<h1>Katalog Barang</h1>

<!-- peringatan jika masih ada transaksi kasir yang sedang berjalan -->
<?php if ($hasActiveCashier): ?>
  <div class="alert peringatan">
    Ada transaksi kasir yang sedang berjalan. <a href="?page=kasir">Kembali ke Kasir</a>
  </div>
<?php endif; ?>

<!-- area notifikasi validasi & informasi di halaman katalog -->
<div id="katalogNotif" class="alert error" hidden role="alert"></div>

<!-- daftar kartu produk katalog -->
<?php if ($products === []): ?>
    <div class="card">
        <p>Belum ada produk yang tersimpan di katalog.</p>
    </div>
<?php else: ?>
    <div class="katalog-grid">
        <?php foreach ($products as $product): ?>
            <?php
            $sku = $product->getSku();
            $name = $product->getName();
            $price = $product->getPrice();

            // bedakan atribut & informasi detail antara produk fisik, digital, atau tipe lain
            if ($product instanceof PhysicalProduct) {
                $typeLabel = 'Fisik';
                $typeAttr = 'physical';
                $stock = max(0, $product->getStock());
                $weight = $product->getWeightGram();
                $outOfStock = $stock <= 0;
            } elseif ($product instanceof DigitalProduct) {
                $typeLabel = 'Digital';
                $typeAttr = 'digital';
                $stock = null;
                $weight = null;
                $outOfStock = false;
            } else {
                $typeLabel = 'Lainnya';
                $typeAttr = 'other';
                $stock = null;
                $weight = null;
                $outOfStock = false;
            }
            ?>
            <div
                class="card-produk"
                data-sku="<?= htmlspecialchars($sku, ENT_QUOTES, 'UTF-8') ?>"
                data-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                data-price="<?= $price ?>"
                data-type="<?= $typeAttr ?>"
                <?php if ($stock !== null): ?>data-stock="<?= $stock ?>"<?php endif; ?>
            >
                <div class="card-top">
                    <span class="jenis-produk"><?= htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="sku"><?= htmlspecialchars($sku, ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <h2><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></h2>

                <p class="keterangan">
                    <?php if ($product instanceof PhysicalProduct): ?>
                        Stok: <strong class="stok-nilai"><?= $stock ?></strong> | Berat: <?= $weight ?> g
                    <?php elseif ($product instanceof DigitalProduct): ?>
                        Link: <?= htmlspecialchars($product->getDownloadUrl(), ENT_QUOTES, 'UTF-8') ?>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </p>

                <div class="card-footer">
                    <strong class="harga"><?= formatRupiah($price) ?></strong>

                    <!-- input jumlah dan tombol tambah item ke keranjang -->
                    <div class="card-aksi">
                        <input
                            type="number"
                            class="input-qty"
                            min="1"
                            <?php if ($stock !== null): ?>max="<?= max(1, $stock) ?>"<?php endif; ?>
                            value="1"
                            aria-label="Jumlah <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                            <?= $outOfStock ? 'disabled' : '' ?>
                        >
                        <button
                            type="button"
                            class="btn-tambah-keranjang<?= $outOfStock ? ' is-out-of-stock' : '' ?>"
                            data-out-of-stock="<?= $outOfStock ? '1' : '0' ?>"
                        >
                            <?= $outOfStock ? 'Habis' : 'Tambah ke keranjang' ?>
                        </button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- tombol floating keranjang belanja -->
<button type="button" class="cart" id="btnBukaKeranjang" aria-label="Buka atau tutup keranjang">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 10">
        <path d="M0 0h16v16H0z" fill="none" />
        <path fill="currentColor"
            d="M5.5 12a1.5 1.5 0 1 1 0 3.001a1.5 1.5 0 0 1 0-3m6-.001a1.5 1.5 0 1 1 0 3.001a1.5 1.5 0 0 1 0-3M3.364 2.047l.151.017a1 1 0 0 1 .756.647l.813 2.29h8.529a1 1 0 0 1 .948 1.315l-1.333 4a1 1 0 0 1-.948.684H5.72c-.43 0-.813-.276-.95-.684l-1.2-3.603l-.956-2.692l-.649-.022a1 1 0 0 1 .069-1.998z" />
    </svg>
    <span class="cart-badge" id="cartCount">0</span>
</button>

<!-- backdrop dan drawer keranjang belanja beserta form lanjut ke kasir -->
<div class="cart-backdrop" id="cartBackdrop"></div>
<aside class="cart-drawer" id="cartDrawer" aria-label="Keranjang Belanja" aria-hidden="true">
    <div class="cart-header">
        <h2>Keranjang</h2>
        <button type="button" class="cart-close" id="btnTutupKeranjang" aria-label="Tutup keranjang">&times;</button>
    </div>

    <div class="cart-body" id="cartItemsContainer">
        <p class="cart-empty">Keranjang masih kosong.</p>
    </div>

    <form class="cart-footer" id="formLanjutKasir" method="POST" action="?page=kasir">
        <input type="hidden" name="cart_items" id="cartPayloadInput">
        <div class="cart-summary">
            <span>Dipilih checkout: <strong id="selectedCount">0</strong> item</span>
            <span>Subtotal: <strong id="selectedSubtotal">Rp 0</strong></span>
        </div>
        <button type="submit" class="btn-lanjut-kasir" id="btnLanjutKasir" disabled>
            <?= $hasActiveCashier ? 'Lanjut ke Kasir (Transaksi Aktif)' : 'Lanjut ke Checkout Kasir' ?>
        </button>
    </form>
</aside>

<!-- logika interaktif keranjang, validasi stok, konfirmasi stok kurang, dan sinkronisasi session -->
<script>
(() => {
    let cart = <?= json_encode($initialCart, JSON_UNESCAPED_UNICODE) ?>;

    const notifEl = document.getElementById('katalogNotif');
    const cartCountEl = document.getElementById('cartCount');
    const cartDrawer = document.getElementById('cartDrawer');
    const cartBackdrop = document.getElementById('cartBackdrop');
    const cartItemsContainer = document.getElementById('cartItemsContainer');
    const selectedCountEl = document.getElementById('selectedCount');
    const selectedSubtotalEl = document.getElementById('selectedSubtotal');
    const cartPayloadInput = document.getElementById('cartPayloadInput');
    const checkoutForm = document.getElementById('formLanjutKasir');
    const btnLanjutKasir = document.getElementById('btnLanjutKasir');
    const btnBukaKeranjang = document.getElementById('btnBukaKeranjang');
    const btnTutupKeranjang = document.getElementById('btnTutupKeranjang');

    let notifTimer = null;

    // tampilkan pesan notifikasi sementara di bagian atas katalog
    const showNotif = (message) => {
        if (!notifEl) return;
        notifEl.textContent = message;
        notifEl.hidden = false;

        if (notifTimer) clearTimeout(notifTimer);
        notifTimer = setTimeout(() => {
            notifEl.hidden = true;
        }, 3500);
    };

    //siapkan payload item yang dicentang untuk dikirim ke halaman kasir
    const syncCartPayload = () => {
        const selectedItems = cart.filter((item) => item.selected);
        cartPayloadInput.value = JSON.stringify(
            selectedItems.map(({ sku, qty }) => ({ sku, qty }))
        );
        btnLanjutKasir.disabled = selectedItems.length === 0;
    };

    //kirim perubahan state keranjang ke server via AJAX agar tersimpan di session
    const saveCartToSession = async () => {
        syncCartPayload();
        try {
            const body = new URLSearchParams({
                session_cart_sync: '1',
                ajax: '1',
                cart_data: JSON.stringify(cart),
            });
            await fetch('?page=katalog', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString(),
            });
        } catch (_) {}
    };

    const formatRp = (num) => 'Rp ' + Number(num || 0).toLocaleString('id-ID');
    const escapeHtml = (str) => String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    //buka atau tutup drawer keranjang dan backdrop-nya
    const setDrawerOpen = (isOpen) => {
        cartDrawer.classList.toggle('is-open', isOpen);
        cartBackdrop.classList.toggle('is-open', isOpen);
        cartDrawer.setAttribute('aria-hidden', String(!isOpen));
    };

    const toggleDrawer = () => {
        setDrawerOpen(!cartDrawer.classList.contains('is-open'));
    };

    //perbarui sisa stok tampilan dan batas input pada tiap kartu produk berdasarkan isi cart
    const syncCardStocks = () => {
        document.querySelectorAll('.card-produk[data-stock]').forEach((card) => {
            const sku = card.dataset.sku;
            const baseStock = Number(card.dataset.stock || 0);
            const inCart = cart.find((item) => item.sku === sku);
            const reservedQty = inCart ? inCart.qty : 0;
            const remainingStock = Math.max(0, baseStock - reservedQty);

            const stockEl = card.querySelector('.stok-nilai');
            const qtyInput = card.querySelector('.input-qty');
            const addBtn = card.querySelector('.btn-tambah-keranjang');

            if (stockEl) {
                stockEl.textContent = String(remainingStock);
            }

            if (qtyInput && addBtn) {
                if (remainingStock <= 0) {
                    qtyInput.value = '1';
                    qtyInput.max = '1';
                    qtyInput.disabled = true;
                    addBtn.textContent = 'Habis';
                    addBtn.classList.add('is-out-of-stock');
                } else {
                    qtyInput.disabled = false;
                    qtyInput.max = String(remainingStock);
                    if (Number(qtyInput.value) > remainingStock) {
                        qtyInput.value = String(remainingStock);
                    }
                    addBtn.textContent = 'Tambah ke keranjang';
                    addBtn.classList.remove('is-out-of-stock');
                }
            }
        });
    };

    //render ulang daftar item di dalam drawer keranjang serta ringkasan item terpilih
    const renderCart = () => {
        const totalQtyAll = cart.reduce((sum, item) => sum + item.qty, 0);
        cartCountEl.textContent = String(totalQtyAll);

        if (cart.length === 0) {
            cartItemsContainer.innerHTML = '<p class="cart-empty">Keranjang masih kosong.</p>';
            selectedCountEl.textContent = '0';
            selectedSubtotalEl.textContent = formatRp(0);
            cartPayloadInput.value = '[]';
            btnLanjutKasir.disabled = true;
            syncCardStocks();
            return;
        }

        cartItemsContainer.innerHTML = cart.map((item, idx) => {
            const hasMaxStock = item.maxStock !== null && item.maxStock !== undefined;
            const maxAttr = hasMaxStock ? `max="${Math.max(0, Number(item.maxStock))}"` : '';

            return `
                <div class="cart-item" data-index="${idx}">
                    <label class="cart-check">
                        <input type="checkbox" class="cart-select" ${item.selected ? 'checked' : ''}>
                        <span class="cart-item-info">
                            <strong>${escapeHtml(item.name)}</strong>
                            <small>${escapeHtml(item.sku)} &bull; ${formatRp(item.price)}</small>
                        </span>
                    </label>
                    <div class="cart-item-controls">
                        <input
                            type="number"
                            class="cart-qty-input"
                            min="1"
                            ${maxAttr}
                            value="${item.qty}"
                        >
                        <button type="button" class="cart-remove" title="Hapus">&times;</button>
                    </div>
                </div>
            `;
        }).join('');

        const selectedItems = cart.filter((item) => item.selected);
        const totalSelectedQty = selectedItems.reduce((sum, item) => sum + item.qty, 0);
        const totalSelectedPrice = selectedItems.reduce((sum, item) => sum + (item.price * item.qty), 0);

        selectedCountEl.textContent = String(totalSelectedQty);
        selectedSubtotalEl.textContent = formatRp(totalSelectedPrice);
        syncCartPayload();
        syncCardStocks();
    };

    //event klik 'Tambah ke keranjang' dengan validasi jumlah & konfirmasi jika stok kurang
    document.querySelectorAll('.card-produk').forEach((card) => {
        const btn = card.querySelector('.btn-tambah-keranjang');
        const qtyInput = card.querySelector('.input-qty');
        if (!btn || !qtyInput) return;

        btn.addEventListener('click', () => {
            const sku = card.dataset.sku;
            const name = card.dataset.name;
            const price = Number(card.dataset.price || 0);
            const maxStock = card.dataset.stock ? Number(card.dataset.stock) : null;

            const existing = cart.find((item) => item.sku === sku);
            const currentInCart = existing ? existing.qty : 0;
            const remainingStock = maxStock !== null ? Math.max(0, maxStock - currentInCart) : Infinity;

            if (maxStock !== null && (maxStock <= 0 || remainingStock <= 0)) {
                showNotif(`Stok produk ${name} (${sku}) habis, produk yang diminta tidak cukup.`);
                return;
            }

            const parsedQty = parseInt(String(qtyInput.value).trim(), 10);
            if (Number.isNaN(parsedQty) || parsedQty <= 0) {
                showNotif(`Jumlah produk ${name} (${sku}) tidak boleh 0 atau minus (minimal 1).`);
                qtyInput.value = '1';
                return;
            }

            let qty = parsedQty;
            if (qty > remainingStock) {
                const shortage = qty - remainingStock;
                const confirmed = window.confirm(
                    `Stok ${name} (${sku}) kurang ${shortage} (tersisa ${remainingStock}). Yakin tetap mau pesan dengan stok yang ada (${remainingStock})?`
                );
                if (!confirmed) {
                    return;
                }
                qty = remainingStock;
            }

            qtyInput.value = '1';
            if (existing) {
                existing.qty += qty;
                existing.selected = true;
            } else {
                cart.push({ sku, name, price, qty, maxStock, selected: true });
            }

            renderCart();
            saveCartToSession();
        });
    });

    //event perubahan centang item atau ubah qty langsung di dalam keranjang
    cartItemsContainer.addEventListener('change', (e) => {
        const row = e.target.closest('.cart-item');
        if (!row) return;
        const idx = Number(row.dataset.index);
        const item = cart[idx];
        if (!item) return;

        if (e.target.classList.contains('cart-select')) {
            item.selected = e.target.checked;
        } else if (e.target.classList.contains('cart-qty-input')) {
            const rawVal = parseInt(String(e.target.value).trim(), 10);
            if (Number.isNaN(rawVal) || rawVal <= 0) {
                showNotif(`Jumlah produk ${item.name} (${item.sku}) tidak boleh 0 atau minus (minimal 1).`);
                e.target.value = String(item.qty);
                return;
            }

            let nextQty = rawVal;
            const hasMaxStock = item.maxStock !== null && item.maxStock !== undefined;

            if (hasMaxStock) {
                const maxAllowed = Math.max(0, Number(item.maxStock));
                if (maxAllowed <= 0) {
                    showNotif(`Stok produk ${item.name} (${item.sku}) sudah habis.`);
                    cart.splice(idx, 1);
                    renderCart();
                    saveCartToSession();
                    return;
                }
                if (nextQty > maxAllowed) {
                    const shortage = nextQty - maxAllowed;
                    const confirmed = window.confirm(
                        `Stok ${item.name} (${item.sku}) kurang ${shortage} (maksimal ${maxAllowed}). Yakin tetap mau pesan dengan stok yang ada (${maxAllowed})?`
                    );
                    if (!confirmed) {
                        e.target.value = String(item.qty);
                        return;
                    }
                    nextQty = maxAllowed;
                }
            }

            item.qty = nextQty;
            e.target.value = String(nextQty);
        }

        renderCart();
        saveCartToSession();
    });

    //hapus satu item dari keranjang
    cartItemsContainer.addEventListener('click', (e) => {
        if (!e.target.classList.contains('cart-remove')) return;
        const row = e.target.closest('.cart-item');
        if (!row) return;
        const idx = Number(row.dataset.index);
        cart.splice(idx, 1);
        renderCart();
        saveCartToSession();
    });

    //pastikan payload item terpilih terisi sebelum form checkout dikirim ke kasir
    checkoutForm?.addEventListener('submit', () => {
        syncCartPayload();
    });

    //listener buka/tutup drawer keranjang
    btnBukaKeranjang?.addEventListener('click', toggleDrawer);
    btnTutupKeranjang?.addEventListener('click', () => setDrawerOpen(false));
    cartBackdrop?.addEventListener('click', () => setDrawerOpen(false));

    //render awal keranjang saat halaman dimuat
    renderCart();
})();
</script>