<?php
if (!defined('ABSPATH') && !defined('RGT_CLI')) {
    exit;
}

/**
 * Mengubah 3 file Mass Update Shopee (Informasi Dasar, Penjualan, Media)
 * menjadi daftar produk katalog. Kelas ini tidak memanggil fungsi WordPress
 * agar bisa diuji di luar WordPress.
 */
class RGT_Shopee {
    /** Kategori toko: slug => nama. */
    const CATEGORIES = array(
        'atif-series' => 'ATIF Series', 'stay-young-series' => 'Stay Young Series', 'toner' => 'Toner', 'moisturizer' => 'Moisturizer',
        'cleanser' => 'Cleanser', 'sunscreen' => 'Sunscreen', 'eye-serum' => 'Eye Serum', 'serum-atif' => 'Serum ATIF', 'atif-cream' => 'ATIF Cream',
        'pro-aging-series' => 'Pro Aging Series', 'twinpack' => 'Twinpack', 'anti-aging-series' => 'Anti Aging Series', 'cerahkan-wajahmu' => 'Cerahkan Wajahmu',
        'atasi-flek-hitam' => 'Atasi Flek Hitam', 'paket-hemat' => 'Amura Bundle', 'cream' => 'Cream', 'serum' => 'Serum', 'lainnya' => 'Lainnya',
    );
    const SAMPLE_MATCH = array();

    /** Kategori dari nama produk; satu produk bisa masuk beberapa kategori. Seri ATIF dan sisanya diatur manual di halaman produk. */
    public static function category($name, $bundle = false) {
        $out = $bundle ? array('paket-hemat') : array();
        $jenis = array('eye-serum' => '\beye', 'toner' => 'toner', 'sunscreen' => 'sunscreen|sunblock|spf', 'cleanser' => 'cleanser|(facial|face|body) wash|foam|sabun|soap',
            'moisturizer' => 'pudding', 'serum' => 'serum|ampoule|essence', 'cream' => 'cream|krim');
        if (!$bundle) {
            foreach ($jenis as $slug => $re) { if (preg_match('/' . $re . '/i', $name)) { $out[] = $slug; break; } }
        }
        $seri = array('stay-young-series' => 'stay young', 'pro-aging-series' => 'pro.?ag(e|ing)', 'twinpack' => 'twin\s?pack',
            'anti-aging-series' => 'ageless|retinol|anti.?aging|keriput|kerutan|garis halus', 'cerahkan-wajahmu' => 'bright|cerah|glow', 'atasi-flek-hitam' => 'flek|dark spot|noda hitam');
        foreach ($seri as $slug => $re) { if (preg_match('/' . $re . '/i', $name)) { $out[] = $slug; } }
        return $out ?: array('lainnya');
    }

    /** Kenali jenis file dari baris kedua kolom A. */
    public static function kind($rows) {
        $k = isset($rows[1][0]) ? trim($rows[1][0]) : '';
        if (in_array($k, array('basic_info', 'sales_info', 'media_info'), true)) {
            return $k;
        }
        return '';
    }

    /** Peta kunci kolom (baris 1) => indeks. */
    private static function columns($rows) {
        $map = array();
        foreach ((array) $rows[0] as $i => $key) {
            $map[trim($key)] = $i;
        }
        return $map;
    }

    /** Baris data: kolom A berupa ID produk (angka). */
    private static function data_rows($rows) {
        $out = array();
        foreach ($rows as $r => $cells) {
            if ($r < 3) {
                continue;
            }
            $id = isset($cells[0]) ? trim($cells[0]) : '';
            if ($id !== '' && ctype_digit($id)) {
                $out[] = $cells;
            }
        }
        return $out;
    }

    private static function cell($cells, $map, $key) {
        return isset($map[$key], $cells[$map[$key]]) ? trim((string) $cells[$map[$key]]) : '';
    }

    /** Token SKU, tanpa pouch hadiah (PCH) dan angka jumlah. */
    public static function sku_tokens($sku) {
        preg_match_all('/[A-Z][A-Z0-9]*(?:-[A-Z0-9]+)*/', strtoupper((string) $sku), $m);
        $out = array();
        foreach ($m[0] as $t) {
            if (strpos($t, 'PCH') !== false || $t === 'X') {
                continue;
            }
            $out[$t] = true;
        }
        return array_keys($out);
    }

    public static function is_bundle($name, $sku, $tokens) {
        if (count($tokens) > 1) {
            return true;
        }
        if (preg_match('/\s2$/', trim((string) $sku))) {
            return true;
        }
        return (bool) preg_match('/bundling|paket|\bset\b|\bduo\b|twin\s?pack|kombo|combo|\bseries\b|\b\d\s*pcs\b|glow up|\bkit\b|[&+\/]\s*(amura|bundling)|\sx\s/i', $name);
    }

    /** Boleh tampil otomatis? Hadiah, mystery box, merek lain, dan stok habis masuk sebagai draft. */
    public static function layak_jual($p) {
        return $p['price'] > 0 && $p['stock'] !== 0
            && !preg_match('/not for sale|free gift|mystery|voucher/i', $p['name'])
            && preg_match('/amura|brighter|rejuvenated/i', $p['name']) && !preg_match('/reglow|notelli|cliniva/i', $p['name']);
    }

    /** Buang varian jatah flash sale Shopee dan varian yang stoknya habis, selama masih ada pilihan lain. */
    private static function varian_jual($vs) {
        foreach (array(function ($v) { return !preg_match('/^FS\b|flash\s?sale/i', $v['name']); }, function ($v) { return $v['stock'] > 0; }) as $f) {
            $sisa = array_values(array_filter($vs, $f));
            if ($sisa) { $vs = $sisa; }
        }
        return $vs;
    }

    /** Nomor BPOM dari deskripsi, mis. "NA 18230113433" => "NA18230113433". */
    public static function bpom($text) {
        if (preg_match('/\bNA\s*\.?\s*(\d{11})\b/i', (string) $text, $m)) {
            return 'NA' . $m[1];
        }
        return '';
    }

    /**
     * @param array $files  kind => rows
     * @return array{products: array, skipped: array, warnings: array}
     */
    public static function build($files) {
        $warnings = array();
        foreach (array('basic_info' => 'Informasi Dasar', 'sales_info' => 'Informasi Penjualan', 'media_info' => 'Informasi Media') as $k => $label) {
            if (empty($files[$k])) {
                $warnings[] = 'File ' . $label . ' belum diunggah.';
            }
        }
        if (empty($files['basic_info'])) {
            return array('products' => array(), 'skipped' => array(), 'warnings' => $warnings);
        }

        // Informasi Dasar.
        $products = array();
        $map = self::columns($files['basic_info']);
        foreach (self::data_rows($files['basic_info']) as $c) {
            $id = self::cell($c, $map, 'et_title_product_id');
            $desc = str_replace(array("\r\n", "\r"), "\n", self::cell($c, $map, 'et_title_product_description'));
            $products[$id] = array(
                'shopee_id'   => $id,
                'sku'         => self::cell($c, $map, 'et_title_parent_sku'),
                'name'        => preg_replace('/\s+/', ' ', self::cell($c, $map, 'et_title_product_name')),
                'description' => $desc,
                'bpom'        => self::bpom($desc),
                'shopee_category' => '',
                'images'      => array(),
                'variants'    => array(),
                'price'       => 0,
                'stock'       => null,
            );
        }

        // Informasi Penjualan.
        if (!empty($files['sales_info'])) {
            $map = self::columns($files['sales_info']);
            $stock_cols = array();
            foreach ($map as $key => $i) {
                if (strpos($key, 'et_title_variation_stock') === 0) {
                    $stock_cols[] = $i;
                }
            }
            foreach (self::data_rows($files['sales_info']) as $c) {
                $id = self::cell($c, $map, 'et_title_product_id');
                if (!isset($products[$id])) {
                    continue;
                }
                $stock = 0;
                foreach ($stock_cols as $i) {
                    $stock += isset($c[$i]) ? (int) $c[$i] : 0;
                }
                $products[$id]['variants'][] = array(
                    'id'    => self::cell($c, $map, 'et_title_variation_id'),
                    'name'  => self::cell($c, $map, 'et_title_variation_name'),
                    'sku'   => self::cell($c, $map, 'et_title_variation_sku'),
                    'price' => (int) round((float) self::cell($c, $map, 'et_title_variation_price')),
                    'stock' => $stock,
                    'image' => '',
                );
            }
        }

        // Informasi Media.
        if (!empty($files['media_info'])) {
            $map = self::columns($files['media_info']);
            foreach (self::data_rows($files['media_info']) as $c) {
                $id = self::cell($c, $map, 'et_title_product_id');
                if (!isset($products[$id])) {
                    continue;
                }
                $imgs = array();
                foreach (array_merge(array('ps_item_cover_image'), array_map(function ($n) {
                    return 'ps_item_image.' . $n;
                }, range(1, 8))) as $key) {
                    $u = self::cell($c, $map, $key);
                    if (preg_match('#^https://[a-z0-9.-]+/#i', $u)) {
                        $imgs[$u] = true;
                    }
                }
                $products[$id]['images'] = array_keys($imgs);
                $cat = self::cell($c, $map, 'et_title_product_category');
                $products[$id]['shopee_category'] = trim(preg_replace('/^\d+\s*-\s*/', '', $cat));
                for ($n = 1; $n <= 50; $n++) {
                    $opt = 'et_title_option_' . $n . '_for_variation_1';
                    if (!isset($map[$opt])) {
                        break;
                    }
                    $oname = self::cell($c, $map, $opt);
                    $oimg = self::cell($c, $map, 'et_title_option_image_' . $n . '_for_variation_1');
                    if ($oname === '' || !preg_match('#^https://#i', $oimg)) {
                        continue;
                    }
                    foreach ($products[$id]['variants'] as &$v) {
                        if (strcasecmp($v['name'], $oname) === 0) {
                            $v['image'] = $oimg;
                        }
                    }
                    unset($v);
                }
                // Urutkan varian seperti di Shopee (urutan opsi di file Media).
                $pos = array();
                for ($n = 1; $n <= 50; $n++) {
                    $opt = 'et_title_option_' . $n . '_for_variation_1';
                    if (!isset($map[$opt])) {
                        break;
                    }
                    $oname = strtolower(self::cell($c, $map, $opt));
                    if ($oname !== '' && !isset($pos[$oname])) {
                        $pos[$oname] = $n;
                    }
                }
                if ($pos) {
                    usort($products[$id]['variants'], function ($a, $b) use ($pos) {
                        $x = isset($pos[strtolower($a['name'])]) ? $pos[strtolower($a['name'])] : 99;
                        $y = isset($pos[strtolower($b['name'])]) ? $pos[strtolower($b['name'])] : 99;
                        return $x - $y;
                    });
                }
            }
        }

        // Turunan: harga, stok, kategori, label.
        $out = array();
        $skipped = array();
        $order = array_flip(array_keys(self::CATEGORIES));
        foreach ($products as $p) {
            if (stripos($p['name'], 'TIDAK UNTUK DIJUAL') !== false) {
                $skipped[] = $p['name'];
                continue;
            }
            $tokens = self::sku_tokens($p['sku']);
            $bundle = self::is_bundle($p['name'], $p['sku'], $tokens);
            $cats = self::category($p['name'], $bundle);
            $p['categories'] = $cats;
            $p['bundle'] = $bundle;
            if ($bundle) {
                // Paket berisi beberapa produk: satu nomor BPOM tidak mewakili isinya.
                $p['bpom'] = '';
            }
            $p['sample_key'] = (!$bundle && count($tokens) === 1 && isset(self::SAMPLE_MATCH[$tokens[0]])) ? $tokens[0] : '';

            $p['variants'] = self::varian_jual($p['variants']);
            $prices = array();
            $stock = 0;
            foreach ($p['variants'] as $v) {
                if ($v['price'] > 0) {
                    $prices[] = $v['price'];
                }
                $stock += $v['stock'];
            }
            $p['price'] = $prices ? min($prices) : 0;
            $p['stock'] = $p['variants'] ? $stock : null;

            $badges = array();
            if (stripos($p['name'], 'CLEARANCE') !== false) {
                $badges[] = 'Clearance';
            }
            $p['badges'] = $badges;
            $p['sort'] = ($bundle ? 100 : 0) + (isset($order[$cats[$bundle && isset($cats[1]) ? 1 : 0]]) ? $order[$cats[$bundle && isset($cats[1]) ? 1 : 0]] : 50);
            $p['jual'] = (bool) self::layak_jual($p);
            $out[] = $p;
        }
        // Nomor BPOM yang sama di dua produk satuan berbeda berarti salah satunya salah ketik: jangan ditampilkan.
        $pakai = array();
        foreach ($out as $i => $p) { if ($p['bpom']) { $pakai[$p['bpom']][$p['sku'] !== '' ? $p['sku'] : $p['name']][] = $i; } }
        foreach ($pakai as $no => $g) {
            if (count($g) < 2) { continue; }
            $nama = array();
            foreach ($g as $is) { foreach ($is as $i) { $out[$i]['bpom'] = ''; $nama[] = substr($out[$i]['name'], 0, 60); } }
            $warnings[] = 'Nomor BPOM ' . $no . ' dipakai beberapa produk, cek deskripsinya: ' . implode('; ', $nama);
        }
        usort($out, function ($a, $b) {
            return $a['sort'] - $b['sort'];
        });
        if (!empty($files['sales_info'])) {
            foreach ($out as $p) {
                if (!$p['variants']) {
                    $warnings[] = 'Harga tidak ditemukan: ' . $p['name'];
                }
            }
        }
        return array('products' => $out, 'skipped' => $skipped, 'warnings' => $warnings);
    }
}
