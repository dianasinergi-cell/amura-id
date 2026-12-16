<?php
if (!defined('ABSPATH') && !defined('RGT_CLI')) {
    exit;
}

/**
 * Pembaca .xlsx minimal (sheet pertama saja), tanpa library tambahan.
 * Cukup untuk file Mass Update dari Shopee Seller Centre.
 */
class RGT_Xlsx {
    /**
     * @return array|WP_Error|string  Baris sebagai array berindeks kolom (0 = A). String berisi pesan bila gagal.
     */
    public static function rows($path) {
        if (!class_exists('ZipArchive')) {
            return 'Ekstensi PHP ZipArchive tidak aktif di server.';
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return 'File bukan Excel (.xlsx) yang valid.';
        }

        $strings = array();
        $ss = $zip->getFromName('xl/sharedStrings.xml');
        if ($ss !== false) {
            $x = self::load($ss);
            if ($x) {
                foreach ($x->si as $si) {
                    $strings[] = self::text($si);
                }
            }
        }

        $sheet_path = self::first_sheet($zip);
        $xml = $sheet_path ? $zip->getFromName($sheet_path) : false;
        $zip->close();
        if ($xml === false) {
            return 'Sheet tidak ditemukan di file.';
        }
        $x = self::load($xml);
        if (!$x) {
            return 'Isi sheet tidak bisa dibaca.';
        }

        $rows = array();
        foreach ($x->sheetData->row as $row) {
            $r = (int) $row['r'] - 1;
            $cells = array();
            foreach ($row->c as $c) {
                $col = self::col_index((string) $c['r']);
                $type = (string) $c['t'];
                if ($type === 's') {
                    $val = isset($strings[(int) $c->v]) ? $strings[(int) $c->v] : '';
                } elseif ($type === 'inlineStr') {
                    $val = self::text($c->is);
                } else {
                    $val = isset($c->v) ? (string) $c->v : '';
                }
                $cells[$col] = $val;
            }
            $rows[$r] = $cells;
        }
        ksort($rows);
        return $rows;
    }

    private static function load($xml) {
        $prev = libxml_use_internal_errors(true);
        $x = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return $x;
    }

    private static function first_sheet($zip) {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb !== false && $rels !== false) {
            $w = self::load($wb);
            $r = self::load($rels);
            if ($w && $r && isset($w->sheets->sheet[0])) {
                $rid = (string) $w->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
                foreach ($r->Relationship as $rel) {
                    if ((string) $rel['Id'] === $rid) {
                        $t = ltrim((string) $rel['Target'], '/');
                        return strpos($t, 'xl/') === 0 ? $t : 'xl/' . $t;
                    }
                }
            }
        }
        return 'xl/worksheets/sheet1.xml';
    }

    private static function text($node) {
        if (isset($node->t)) {
            $s = '';
            foreach (isset($node->t) ? $node->t : array() as $t) {
                $s .= (string) $t;
            }
            foreach (isset($node->r) ? $node->r : array() as $run) {
                $s .= (string) $run->t;
            }
            return $s;
        }
        $s = '';
        foreach (isset($node->r) ? $node->r : array() as $run) {
            $s .= (string) $run->t;
        }
        return $s;
    }

    private static function col_index($ref) {
        $letters = preg_replace('/\d+/', '', $ref);
        $n = 0;
        for ($i = 0, $l = strlen($letters); $i < $l; $i++) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }
        return $n - 1;
    }
}
