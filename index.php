<?php
/**
 * index.php - Halaman tunggal aplikasi (controller + tampilan).
 *
 * Alur kerja:
 *   1. session_start() -> state aplikasi disimpan di $_SESSION['hotel'].
 *   2. Bila POST  : jalankan aksi (tambah/ubah/checkout/enqueue/dequeue/undo/reset),
 *                   simpan pesan, lalu REDIRECT (pola Post-Redirect-Get).
 *   3. Bila GET   : hitung data tampilan (sorting & searching) lalu render HTML.
 * Seluruh logika struktur data berada di functions.php.
 */
session_start();
require_once __DIR__ . '/functions.php';

/** Mengambil nilai lama form (bila pengiriman sebelumnya gagal) atau nilai bawaan. */
function nilaiForm(array $lama, string $kunci, string $bawaan = ''): string
{
    if (isset($lama[$kunci]) && is_scalar($lama[$kunci])) {
        return (string)$lama[$kunci];
    }
    return $bawaan;
}

/** Persentase untuk bar kapasitas. */
function persen(int $nilai, int $total): int
{
    if ($total <= 0) {
        return 0;
    }
    return (int)round($nilai * 100 / $total);
}

// ---------- Menu yang aktif ----------
$menu = ambilInput($_GET, 'menu');
if ($menu !== 'petunjuk' && $menu !== 'keluar' && $menu !== 'selesai') {
    $menu = 'dashboard';
}

// ---------- Keluar: hapus seluruh session ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ambilInput($_POST, 'aksi') === 'keluar') {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php?menu=selesai');
    exit;
}

// ---------- Inisialisasi otomatis: 10 data contoh saat pertama kali dibuka ----------
if ($menu !== 'selesai') {
    if (!isset($_SESSION['hotel'])) {
        $_SESSION['hotel'] = [];
        isiDataContoh($_SESSION['hotel']);
    }
    $h = &$_SESSION['hotel']; // $h = seluruh struktur data aplikasi
}

// ---------- Pemrosesan aksi (POST) ----------
if ($menu !== 'selesai' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi    = ambilInput($_POST, 'aksi');
    $tujuan  = 'index.php?menu=dashboard';
    $jangkar = '';
    switch ($aksi) {
        case 'tambah':
            $hasil = aksiTambah($h, $_POST);
            if (!$hasil['ok']) {
                $_SESSION['old'] = $_POST; // pertahankan isian form agar tidak mengetik ulang
            }
            $jangkar = '#form-tambah';
            break;
        case 'ubah':
            $hasil = aksiUbah($h, $_POST);
            if (!$hasil['ok']) {
                $tujuan .= '&edit=' . urlencode(strtoupper(ambilInput($_POST, 'kode')));
            }
            $jangkar = '#tabel';
            break;
        case 'checkout':
            $hasil = aksiCheckout($h, $_POST);
            $jangkar = '#tabel';
            break;
        case 'enqueue':
            $hasil = aksiEnqueue($h, $_POST);
            $jangkar = '#antrean';
            break;
        case 'dequeue':
            $hasil = aksiProsesAntrean($h);
            $jangkar = '#antrean';
            break;
        case 'undo':
            $hasil = aksiUndo($h);
            $jangkar = '#stack';
            break;
        case 'bersihkan_stack':
            $hasil = aksiBersihkanStack($h);
            $jangkar = '#stack';
            break;
        case 'reset':
            isiDataContoh($h);
            unset($_SESSION['urut']);
            $hasil = hasil(true, 'Data direset: 10 reservasi contoh, denah kamar, stack kosong, dan 4 tamu antrean contoh dimuat ulang.');
            break;
        default:
            $hasil = hasil(false, 'Aksi tidak dikenali.');
    }
    flashTambah($hasil['ok'] ? 'sukses' : 'error', $hasil['pesan']);
    header('Location: ' . $tujuan . $jangkar);
    exit;
}

// ---------- Data tampilan (GET) ----------
$cari = null;
$tampil = [];
$urut = 'none';
$statSort = ['pass' => 0, 'banding' => 0, 'tukar' => 0];
$edit = '';
$idxEdit = -1;
$old = [];

if ($menu === 'dashboard') {
    // Pilihan urutan disimpan di session agar tetap berlaku setelah aksi lain.
    if (isset($_GET['urut'])) {
        $pilih = ambilInput($_GET, 'urut');
        $_SESSION['urut'] = ($pilih === 'nama_tamu' || $pilih === 'total_harga') ? $pilih : 'none';
    }
    $urut = isset($_SESSION['urut']) ? $_SESSION['urut'] : 'none';

    if ($urut === 'none') {
        $tampil = $h['reservasi'];                                         // urutan masuk (asli)
    } else {
        $tampil = bubbleSort($h['reservasi'], $h['jumlah'], $urut, $statSort); // salinan terurut
    }

    // Pencarian (Linear / Binary Search)
    if (isset($_GET['q'])) {
        $by   = (ambilInput($_GET, 'by') === 'nama') ? 'nama_tamu' : 'kode_reservasi';
        $algo = (ambilInput($_GET, 'algo') === 'binary') ? 'binary' : 'linear';
        $cari = jalankanPencarian($h, ambilInput($_GET, 'q'), $by, $algo);
    }

    // Mode ubah (form Update)
    $edit = strtoupper(ambilInput($_GET, 'edit'));
    if ($edit !== '') {
        $idxEdit = cariIndeksKode($h, $edit);
    }

    // Isian lama form tambah (bila gagal) dibaca sekali lalu dihapus.
    $old = isset($_SESSION['old']) ? $_SESSION['old'] : [];
    unset($_SESSION['old']);
}

$pesanFlash = ($menu !== 'selesai') ? flashAmbil() : [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sistem Reservasi Kamar Hotel - Struktur Data</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">
    <div class="brand">Hotel Nusantara
        <small>Sistem reservasi kamar - Mini Proyek UAS Struktur Data</small>
    </div>
    <nav class="tabs" aria-label="Menu utama">
        <a class="tab <?= $menu === 'dashboard' ? 'aktif' : '' ?>" href="index.php?menu=dashboard">Dashboard</a>
        <a class="tab <?= $menu === 'petunjuk' ? 'aktif' : '' ?>" href="index.php?menu=petunjuk">Petunjuk penggunaan</a>
        <a class="tab <?= ($menu === 'keluar' || $menu === 'selesai') ? 'aktif' : '' ?>" href="index.php?menu=keluar">Keluar / reset sesi</a>
    </nav>
</header>

<main class="container">

<?php if (isset($pesanFlash[0])): ?>
    <div class="flash-wrap" role="status">
    <?php for ($i = 0; isset($pesanFlash[$i]); $i++): ?>
        <div class="flash <?= e($pesanFlash[$i]['tipe']) ?>"><?= e($pesanFlash[$i]['teks']) ?></div>
    <?php endfor; ?>
    </div>
<?php endif; ?>

<?php if ($menu === 'dashboard'): ?>
<?php
    $jumlahKosong = denahHitungKosong($h);
    $peek         = stackPeek($h['stack']);
    $depan        = queueFront($h['queue']);
    $kamarBerikut = denahKamarKosongPertama($h);
    $kodeSaran    = buatKodeBaru($h);
?>

    <div class="toolbar">
        <h2 class="grow">Dashboard operasional</h2>
        <form class="inline" method="post" action="index.php" onsubmit="return confirm('Reset semua data ke 10 data contoh?');">
            <input type="hidden" name="aksi" value="reset">
            <button class="btn" type="submit">Reset ke 10 data contoh</button>
        </form>
    </div>

    <!-- ===== Ringkasan kapasitas ===== -->
    <section class="stats" aria-label="Ringkasan">
        <div class="stat">
            <div class="label">Reservasi aktif (Array 1D)</div>
            <div class="nilai"><?= (int)$h['jumlah'] ?> <span>/ <?= MAX_RESERVASI ?></span></div>
            <div class="bar"><i style="width: <?= persen($h['jumlah'], MAX_RESERVASI) ?>%"></i></div>
        </div>
        <div class="stat">
            <div class="label">Kamar kosong (Array 2D)</div>
            <div class="nilai"><?= $jumlahKosong ?> <span>/ <?= JUMLAH_LANTAI * KAMAR_PER_LANTAI ?></span></div>
            <div class="bar"><i style="width: <?= persen($jumlahKosong, JUMLAH_LANTAI * KAMAR_PER_LANTAI) ?>%"></i></div>
        </div>
        <div class="stat">
            <div class="label">Riwayat Undo (Stack)</div>
            <div class="nilai"><?= (int)$h['stack']['top'] + 1 ?> <span>/ <?= MAX_STACK ?></span></div>
            <div class="bar"><i style="width: <?= persen($h['stack']['top'] + 1, MAX_STACK) ?>%"></i></div>
        </div>
        <div class="stat">
            <div class="label">Antrean tamu (Queue)</div>
            <div class="nilai"><?= (int)$h['queue']['count'] ?> <span>/ <?= MAX_QUEUE ?></span></div>
            <div class="bar"><i style="width: <?= persen($h['queue']['count'], MAX_QUEUE) ?>%"></i></div>
        </div>
    </section>

    <!-- ===== Denah kamar + form tambah ===== -->
    <div class="grid-2 grid-denah">
        <section class="card" id="denah">
            <div class="card-head">
                <h2>Denah kamar (Array 2D)</h2>
                <p class="muted">Matriks <code>$denah_kamar[lantai][kamar]</code>: baris = lantai 1-4, kolom = nomor kamar 1-5. Klik kamar hijau untuk mengisi form reservasi.</p>
            </div>
            <div class="denah">
                <div class="denah-row denah-head">
                    <span></span>
                    <?php for ($k = 1; $k <= KAMAR_PER_LANTAI; $k++): ?>
                        <span class="kolom">Kamar <?= $k ?></span>
                    <?php endfor; ?>
                </div>
                <?php for ($l = 1; $l <= JUMLAH_LANTAI; $l++): ?>
                <div class="denah-row">
                    <div class="lantai">Lantai <?= $l ?></div>
                    <?php for ($k = 1; $k <= KAMAR_PER_LANTAI; $k++): ?>
                        <?php $isi = $h['denah'][$l][$k]; ?>
                        <?php if ($isi === KAMAR_KOSONG): ?>
                            <a class="kamar kosong" href="index.php?menu=dashboard&amp;lantai=<?= $l ?>&amp;kamar=<?= $k ?>#form-tambah"
                               title="Kamar <?= nomorKamar($l, $k) ?> kosong - klik untuk memesan">
                                <b><?= nomorKamar($l, $k) ?></b>
                                <span>Kosong</span>
                                <small>[<?= $l ?>][<?= $k ?>]</small>
                            </a>
                        <?php else: ?>
                            <?php
                                $ri   = cariIndeksKode($h, $isi);
                                $nama = ($ri !== -1) ? $h['reservasi'][$ri]['nama_tamu'] : '';
                            ?>
                            <div class="kamar terisi" title="Kamar <?= nomorKamar($l, $k) ?> ditempati <?= e($nama) ?>">
                                <b><?= nomorKamar($l, $k) ?></b>
                                <span><?= e($isi) ?></span>
                                <small><?= e($nama) ?></small>
                            </div>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
                <?php endfor; ?>
            </div>
            <div class="legenda">
                <span><i class="h"></i>Kosong</span>
                <span><i class="m"></i>Terisi (kode reservasi)</span>
            </div>
        </section>

        <section class="card" id="form-tambah">
            <div class="card-head">
                <h2>Tambah reservasi</h2>
                <p class="muted">Create pada Array 1D. Kamar harus kosong, kode tidak boleh kembar.</p>
            </div>
            <form method="post" action="index.php" novalidate>
                <input type="hidden" name="aksi" value="tambah">
                <div class="form-grid">
                    <div class="field">
                        <label for="f-kode">Kode reservasi</label>
                        <input type="text" id="f-kode" name="kode" maxlength="10" autocomplete="off"
                               value="<?= e(nilaiForm($old, 'kode', $kodeSaran)) ?>" placeholder="Contoh: RSV011">
                    </div>
                    <div class="field">
                        <label for="f-nama">Nama tamu</label>
                        <input type="text" id="f-nama" name="nama" maxlength="40" autocomplete="off"
                               value="<?= e(nilaiForm($old, 'nama')) ?>" placeholder="Nama lengkap">
                    </div>
                    <div class="field">
                        <label for="f-lantai">Lantai (1-4)</label>
                        <input type="number" id="f-lantai" name="lantai"
                               value="<?= e(nilaiForm($old, 'lantai', ambilInput($_GET, 'lantai'))) ?>">
                    </div>
                    <div class="field">
                        <label for="f-kamar">Nomor kamar (1-5)</label>
                        <input type="number" id="f-kamar" name="kamar"
                               value="<?= e(nilaiForm($old, 'kamar', ambilInput($_GET, 'kamar'))) ?>">
                    </div>
                    <div class="field penuh">
                        <label for="f-lama">Lama inap (malam, 1-<?= MAX_LAMA_INAP ?>)</label>
                        <input type="number" id="f-lama" name="lama" value="<?= e(nilaiForm($old, 'lama')) ?>">
                    </div>
                </div>
                <div class="aksi-baris">
                    <button class="btn primary" type="submit">Simpan reservasi</button>
                </div>
            </form>
            <table class="tarif">
                <tr><th>Lantai</th><th>Tarif per malam</th></tr>
                <?php for ($l = 1; $l <= JUMLAH_LANTAI; $l++): ?>
                    <tr><td>Lantai <?= $l ?></td><td><?= rupiah(hargaPerMalam($l)) ?></td></tr>
                <?php endfor; ?>
            </table>
        </section>
    </div>

    <!-- ===== Tabel reservasi (Array 1D) + Sorting ===== -->
    <section class="card" id="tabel">
        <div class="card-head">
            <h2>Daftar reservasi aktif (Array 1D)</h2>
            <p class="muted">Urutan dilakukan dengan Bubble Sort pada salinan data, sehingga urutan asli di array (urutan masuk) tidak berubah.</p>
        </div>

        <div class="toolbar">
            <span>Urutkan:</span>
            <a class="btn small <?= $urut === 'none' ? 'aktif' : '' ?>" href="index.php?menu=dashboard&amp;urut=none#tabel">Urutan masuk</a>
            <a class="btn small <?= $urut === 'nama_tamu' ? 'aktif' : '' ?>" href="index.php?menu=dashboard&amp;urut=nama_tamu#tabel">Nama tamu A-Z</a>
            <a class="btn small <?= $urut === 'total_harga' ? 'aktif' : '' ?>" href="index.php?menu=dashboard&amp;urut=total_harga#tabel">Total harga termurah</a>
            <?php if ($urut !== 'none'): ?>
                <span class="muted">Bubble Sort: <?= (int)$statSort['pass'] ?> pass, <?= (int)$statSort['banding'] ?> perbandingan, <?= (int)$statSort['tukar'] ?> penukaran</span>
            <?php endif; ?>
        </div>

        <?php if ($idxEdit !== -1): ?>
            <?php $re = $h['reservasi'][$idxEdit]; ?>
            <div class="card sorot" id="form-ubah">
                <h3>Ubah reservasi <?= e($re['kode_reservasi']) ?></h3>
                <p class="muted">Kamar <?= nomorKamar($re['lantai'], $re['nomor_kamar']) ?> (tarif <?= rupiah($re['harga_per_malam']) ?> per malam). Total harga dihitung ulang otomatis.</p>
                <form method="post" action="index.php" novalidate>
                    <input type="hidden" name="aksi" value="ubah">
                    <input type="hidden" name="kode" value="<?= e($re['kode_reservasi']) ?>">
                    <div class="form-grid">
                        <div class="field">
                            <label for="u-nama">Nama tamu</label>
                            <input type="text" id="u-nama" name="nama" maxlength="40" value="<?= e($re['nama_tamu']) ?>">
                        </div>
                        <div class="field">
                            <label for="u-lama">Lama inap (malam)</label>
                            <input type="number" id="u-lama" name="lama" value="<?= e($re['lama_inap']) ?>">
                        </div>
                    </div>
                    <div class="aksi-baris">
                        <button class="btn primary" type="submit">Simpan perubahan</button>
                        <a class="btn" href="index.php?menu=dashboard#tabel">Batal</a>
                    </div>
                </form>
            </div>
        <?php elseif ($edit !== ''): ?>
            <div class="flash warning">Reservasi dengan kode "<?= e($edit) ?>" tidak ditemukan, jadi tidak bisa diubah.</div>
        <?php endif; ?>

        <?php if (arrayKosong($h)): ?>
            <div class="kosong-info">Array reservasi kosong (0 dari <?= MAX_RESERVASI ?> slot terpakai). Tambahkan reservasi, proses antrean, atau reset ke data contoh.</div>
        <?php else: ?>
            <div class="tabel-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>No</th><th>Kode</th><th>Nama tamu</th><th>Lantai</th><th>Kamar</th>
                            <th class="angka">Lama inap</th><th class="angka">Harga/malam</th><th class="angka">Total harga</th><th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php for ($i = 0; $i < $h['jumlah']; $i++): ?>
                        <?php $r = $tampil[$i]; ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= e($r['kode_reservasi']) ?></strong></td>
                            <td><?= e($r['nama_tamu']) ?></td>
                            <td><?= e($r['lantai']) ?></td>
                            <td><?= e($r['nomor_kamar']) ?></td>
                            <td class="angka"><?= e($r['lama_inap']) ?> malam</td>
                            <td class="angka"><?= rupiah($r['harga_per_malam']) ?></td>
                            <td class="angka"><strong><?= rupiah($r['total_harga']) ?></strong></td>
                            <td class="aksi">
                                <a class="btn small" href="index.php?menu=dashboard&amp;edit=<?= urlencode($r['kode_reservasi']) ?>#form-ubah">Ubah</a>
                                <form class="inline" method="post" action="index.php"
                                      onsubmit="return confirm('Checkout reservasi <?= e($r['kode_reservasi']) ?>?');">
                                    <input type="hidden" name="aksi" value="checkout">
                                    <input type="hidden" name="kode" value="<?= e($r['kode_reservasi']) ?>">
                                    <button class="btn small danger" type="submit">Checkout</button>
                                </form>
                            </td>
                        </tr>
                    <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- ===== Pencarian ===== -->
    <section class="card" id="cari">
        <div class="card-head">
            <h2>Cari reservasi</h2>
            <p class="muted">Linear Search memeriksa data satu per satu (nama boleh sebagian). Binary Search mengurutkan data dahulu dengan Bubble Sort, lalu mencari nilai yang persis sama.</p>
        </div>
        <form class="form-inline" method="get" action="index.php#cari" novalidate>
            <input type="hidden" name="menu" value="dashboard">
            <select name="by" aria-label="Cari berdasarkan">
                <option value="kode" <?= (ambilInput($_GET, 'by') !== 'nama') ? 'selected' : '' ?>>Kode reservasi</option>
                <option value="nama" <?= (ambilInput($_GET, 'by') === 'nama') ? 'selected' : '' ?>>Nama tamu</option>
            </select>
            <select name="algo" aria-label="Algoritma">
                <option value="linear" <?= (ambilInput($_GET, 'algo') !== 'binary') ? 'selected' : '' ?>>Linear Search</option>
                <option value="binary" <?= (ambilInput($_GET, 'algo') === 'binary') ? 'selected' : '' ?>>Binary Search</option>
            </select>
            <input type="text" name="q" value="<?= e(ambilInput($_GET, 'q')) ?>" placeholder="Contoh: RSV007 atau Dewi" aria-label="Kata kunci">
            <button class="btn primary" type="submit">Cari</button>
        </form>

        <?php if ($cari !== null): ?>
            <div class="hasil <?= e($cari['tipe']) ?>" style="margin-top: .9rem; margin-bottom: 0;">
                <strong><?= e($cari['pesan']) ?></strong>
                <?php if ($cari['tipe'] !== 'error'): ?>
                    <p class="meta">
                        Algoritma: <?= $cari['algo'] === 'binary' ? 'Binary Search' : 'Linear Search' ?>,
                        jumlah perbandingan: <?= (int)$cari['banding'] ?>
                        <?php if ($cari['statSort'] !== null): ?>
                            (data diurutkan dahulu: <?= (int)$cari['statSort']['pass'] ?> pass Bubble Sort, <?= (int)$cari['statSort']['tukar'] ?> penukaran)
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
                <?php if ($cari['jumlah'] > 0): ?>
                    <div class="tabel-wrap">
                        <table class="data">
                            <thead>
                                <tr><th>Kode</th><th>Nama tamu</th><th>Kamar</th><th class="angka">Lama inap</th><th class="angka">Total harga</th></tr>
                            </thead>
                            <tbody>
                            <?php for ($i = 0; $i < $cari['jumlah']; $i++): ?>
                                <?php $c = $cari['hasil'][$i]; ?>
                                <tr>
                                    <td><strong><?= e($c['kode_reservasi']) ?></strong></td>
                                    <td><?= e($c['nama_tamu']) ?></td>
                                    <td><?= nomorKamar($c['lantai'], $c['nomor_kamar']) ?> (lantai <?= e($c['lantai']) ?>, kamar <?= e($c['nomor_kamar']) ?>)</td>
                                    <td class="angka"><?= e($c['lama_inap']) ?> malam</td>
                                    <td class="angka"><?= rupiah($c['total_harga']) ?></td>
                                </tr>
                            <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- ===== Stack & Queue ===== -->
    <div class="grid-2">
        <section class="card" id="stack">
            <div class="card-head">
                <h2>Stack: riwayat Undo (LIFO)</h2>
                <p class="muted">Kapasitas <?= MAX_STACK ?>. Aksi terakhir berada di puncak dan dibatalkan lebih dahulu.</p>
            </div>
            <div class="info-box <?= $peek === null ? 'kosong' : '' ?>">
                <code>$top = <?= (int)$h['stack']['top'] ?></code>
                <?php if ($peek === null): ?>
                    Peek: stack kosong.
                <?php else: ?>
                    Peek: <strong><?= e(deskripsiAksi($peek)) ?></strong>
                <?php endif; ?>
            </div>
            <div class="stack">
                <?php for ($i = MAX_STACK - 1; $i >= 0; $i--): ?>
                    <?php $item = $h['stack']['data'][$i]; ?>
                    <div class="slot <?= $item !== null ? 'isi' : '' ?> <?= $i === $h['stack']['top'] ? 'top' : '' ?>">
                        <span class="idx">[<?= $i ?>]</span>
                        <span class="teks"><?= $item !== null ? e(deskripsiAksi($item)) : 'kosong' ?></span>
                        <?php if ($i === $h['stack']['top']): ?><span class="penanda">TOP</span><?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <div class="aksi-baris">
                <form class="inline" method="post" action="index.php">
                    <input type="hidden" name="aksi" value="undo">
                    <button class="btn primary" type="submit">Undo aksi terakhir (pop)</button>
                </form>
                <form class="inline" method="post" action="index.php">
                    <input type="hidden" name="aksi" value="bersihkan_stack">
                    <button class="btn" type="submit">Bersihkan riwayat</button>
                </form>
            </div>
        </section>

        <section class="card" id="antrean">
            <div class="card-head">
                <h2>Queue: antrean tamu (FIFO)</h2>
                <p class="muted">Kapasitas <?= MAX_QUEUE ?>. Tamu yang paling dulu masuk (front) diproses lebih dahulu.</p>
            </div>
            <div class="info-box <?= $depan === null ? 'kosong' : '' ?>">
                <code>$front = <?= (int)$h['queue']['front'] ?></code>
                <code>$rear = <?= (int)$h['queue']['rear'] ?></code>
                <code>count = <?= (int)$h['queue']['count'] ?></code><br>
                <?php if ($depan === null): ?>
                    Front/Peek: antrean kosong.
                <?php else: ?>
                    Front/Peek: <strong><?= e($depan['tiket']) ?> - <?= e($depan['nama_tamu']) ?></strong> (<?= e($depan['lama_inap']) ?> malam).
                    <?php if ($kamarBerikut !== null): ?>
                        Kamar kosong berikutnya: <?= nomorKamar($kamarBerikut['lantai'], $kamarBerikut['kamar']) ?>.
                    <?php else: ?>
                        Tidak ada kamar kosong.
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <div class="queue">
                <?php for ($i = 0; $i < MAX_QUEUE; $i++): ?>
                    <?php
                        $q       = $h['queue']['data'][$i];
                        $isFront = ($q !== null && $i === $h['queue']['front']);
                        $isRear  = ($q !== null && $i === $h['queue']['rear']);
                    ?>
                    <div class="qslot <?= $q !== null ? 'isi' : '' ?> <?= $isFront ? 'front' : '' ?>">
                        <span class="idx">[<?= $i ?>]
                            <?php if ($isFront): ?><span class="penanda">FRONT</span><?php endif; ?>
                            <?php if ($isRear): ?><span class="penanda r">REAR</span><?php endif; ?>
                        </span>
                        <?php if ($q !== null): ?>
                            <b><?= e($q['nama_tamu']) ?></b>
                            <span><?= e($q['tiket']) ?>, <?= e($q['lama_inap']) ?> malam</span>
                        <?php else: ?>
                            <span>kosong</span>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <form method="post" action="index.php" novalidate>
                <input type="hidden" name="aksi" value="enqueue">
                <div class="form-grid">
                    <div class="field">
                        <label for="q-nama">Nama tamu</label>
                        <input type="text" id="q-nama" name="nama" maxlength="40" autocomplete="off" placeholder="Nama calon tamu">
                    </div>
                    <div class="field">
                        <label for="q-lama">Lama inap (malam)</label>
                        <input type="number" id="q-lama" name="lama">
                    </div>
                </div>
                <div class="aksi-baris">
                    <button class="btn primary" type="submit">Tambah ke antrean (enqueue)</button>
                </div>
            </form>
            <form class="aksi-baris" method="post" action="index.php">
                <input type="hidden" name="aksi" value="dequeue">
                <button class="btn" type="submit">Proses tamu terdepan ke kamar kosong (dequeue)</button>
            </form>
        </section>
    </div>

<?php elseif ($menu === 'petunjuk'): ?>

    <section class="card prose">
        <h2>Tentang aplikasi</h2>
        <p>Aplikasi ini mensimulasikan reservasi kamar hotel (4 lantai x 5 kamar). Seluruh data disimpan sementara di <code>$_SESSION</code>, tanpa database. Struktur data ditulis manual di <code>functions.php</code>.</p>

        <h2>Langkah cepat di Dashboard</h2>
        <ol>
            <li><strong>Lihat denah.</strong> Kotak hijau berarti kamar kosong, kotak merah berarti terisi dan menampilkan kode reservasi serta nama tamu. Klik kotak hijau untuk mengisi lantai dan kamar pada form.</li>
            <li><strong>Tambah reservasi.</strong> Isi kode (tidak boleh kembar), nama, lantai 1-4, kamar 1-5, dan lama inap. Total harga = tarif lantai x lama inap.</li>
            <li><strong>Ubah.</strong> Klik tombol Ubah pada baris tabel untuk mengganti nama atau lama inap. Total harga dihitung ulang.</li>
            <li><strong>Checkout.</strong> Menghapus reservasi dari Array 1D dan mengembalikan kamar menjadi kosong di denah.</li>
            <li><strong>Urutkan.</strong> Pilih Nama tamu A-Z atau Total harga termurah (Bubble Sort).</li>
            <li><strong>Cari.</strong> Pilih kode atau nama, pilih Linear atau Binary Search, lalu isi kata kunci.</li>
            <li><strong>Antrean.</strong> Tambah tamu ke antrean (enqueue). Tombol dequeue memindahkan tamu terdepan ke kamar kosong pertama dan membuat reservasi baru.</li>
            <li><strong>Undo.</strong> Membatalkan aksi terakhir (tambah, ubah, checkout, atau proses antrean) sesuai urutan LIFO di Stack.</li>
        </ol>

        <h2>Aturan dan batas</h2>
        <ul>
            <li>Array reservasi maksimal 20, Stack maksimal 10 riwayat, Queue maksimal 10 tamu.</li>
            <li>Bila Stack riwayat penuh (10/10), aksi yang perlu dicatat (tambah, ubah, checkout, proses antrean) ditolak sampai Anda menekan Undo atau Bersihkan riwayat. Hal ini menjaga agar Undo selalu konsisten dengan data.</li>
            <li>Undo pada Stack kosong atau dequeue pada antrean kosong menampilkan pesan underflow, bukan error.</li>
            <li>Input tidak valid (kosong, negatif, lantai di luar 1-4, kamar di luar 1-5, kode kembar, kamar terisi) ditolak dengan pesan penjelasan.</li>
            <li>Penambahan ke antrean tidak masuk Stack karena tidak mengubah reservasi.</li>
        </ul>

        <h2>Struktur data yang dipakai</h2>
        <ul>
            <li><strong>Array 1D</strong>: daftar reservasi aktif.</li>
            <li><strong>Array 2D</strong>: denah kamar, sel berisi KOSONG atau kode reservasi.</li>
            <li><strong>Stack (LIFO)</strong>: riwayat aksi untuk Undo, memakai pointer <code>$top</code>.</li>
            <li><strong>Queue (FIFO)</strong>: antrean tamu, memakai pointer <code>$front</code> dan <code>$rear</code>.</li>
            <li><strong>Bubble Sort</strong>, <strong>Linear Search</strong>, dan <strong>Binary Search</strong>.</li>
        </ul>
    </section>

<?php elseif ($menu === 'keluar'): ?>

    <section class="card prose">
        <h2>Keluar / reset sesi</h2>
        <p>Data hanya tersimpan selama sesi browser berjalan. Pilih salah satu:</p>
        <div class="aksi-baris">
            <form class="inline" method="post" action="index.php" onsubmit="return confirm('Reset semua data ke 10 data contoh?');">
                <input type="hidden" name="aksi" value="reset">
                <button class="btn primary" type="submit">Reset ke 10 data contoh</button>
            </form>
            <form class="inline" method="post" action="index.php" onsubmit="return confirm('Akhiri sesi dan hapus seluruh data?');">
                <input type="hidden" name="aksi" value="keluar">
                <button class="btn danger" type="submit">Keluar dan hapus sesi</button>
            </form>
        </div>
    </section>

<?php else: ?>

    <section class="card prose">
        <h2>Sesi telah diakhiri</h2>
        <p>Seluruh data sesi sudah dihapus. Membuka Dashboard kembali akan memuat 10 data contoh yang baru.</p>
        <a class="btn primary" href="index.php?menu=dashboard">Mulai sesi baru</a>
    </section>

<?php endif; ?>

</main>

<footer class="footer">Mini Proyek UAS Struktur Data - PHP Native, data di $_SESSION</footer>

</body>
</html>
