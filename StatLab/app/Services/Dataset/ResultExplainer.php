<?php

namespace App\Services\Dataset;

/**
 * Menyusun penjelasan dalam bahasa Indonesia untuk setiap bagian dashboard analisis.
 *
 * Semua kalimat dirakit dari ANGKA hasil analisis milik peneliti itu sendiri (rata-rata, selisih, nilai-p,
 * ukuran efek, jumlah data, dst.), bukan teks tetap. Cabang kalimat ditentukan oleh data: misalnya hasil
 * signifikan karena selisih besar berbeda penjelasannya dengan signifikan karena sampel besar.
 *
 * Bentuk keluaran selalu sama:
 *   array<int, array{title: string, paragraphs: array<int, string>, items: array<int, string>}>
 *
 * Kelas ini murni (tanpa Eloquent/HTTP/Storage) sehingga mudah diuji.
 */
final class ResultExplainer
{
    // ================================================================== Ringkasan data

    /**
     * @param  array<string, int>  $missingByColumn  nama kolom => jumlah sel kosong (hanya yang > 0), terurut menurun
     * @param  array<int, string>  $filterDescriptions
     * @return array<int, array<string, mixed>>
     */
    public function summary(int $filtered, int $total, int $variables, int $numeric, int $categorical, int $missingCells, int $totalCells, array $missingByColumn, array $filterDescriptions): array
    {
        $out = [];

        // 1) Data yang dianalisis
        $p = [];
        if ($filterDescriptions !== [] && $total > 0) {
            $share = $filtered / $total * 100;
            $p[] = 'Filter aktif menyisakan '.number_format($filtered).' dari '.number_format($total).' baris ('.$this->n($share, 1).'%). '
                .'Seluruh statistik, grafik, dan uji di bawah hanya memakai baris yang tersisa ini, jadi angkanya bisa berbeda dari data lengkap.';
            if ($share < 20) {
                $p[] = 'Filter Anda sangat ketat (kurang dari seperlima data). Hasil dari subset sekecil ini lebih mudah berubah-ubah dan belum tentu mewakili seluruh populasi.';
            }
        } else {
            $p[] = 'Analisis memakai seluruh '.number_format($filtered).' baris tanpa filter.';
        }
        $p[] = $this->sampleSizeComment($filtered);
        $out[] = $this->section('Data yang dianalisis', $p);

        // 2) Kelengkapan data
        $pct = $totalCells > 0 ? $missingCells / $totalCells * 100 : 0.0;
        $p = [];
        $items = [];
        if ($missingCells === 0) {
            $p[] = 'Tidak ada sel kosong, jadi setiap perhitungan memakai data selengkapnya dan tidak ada baris yang terbuang.';
        } else {
            $level = match (true) {
                $pct < 5 => 'masih tergolong kecil dan umumnya tidak mengganggu hasil',
                $pct < 20 => 'cukup berarti dan perlu diperhatikan',
                default => 'besar dan dapat memengaruhi kepercayaan hasil',
            };
            $p[] = number_format($missingCells).' sel kosong ('.$this->n($pct, 1).'% dari seluruh sel) — '.$level.'. '
                .'Sel kosong diabaikan per variabel; uji yang membutuhkan beberapa variabel sekaligus hanya memakai baris yang lengkap sehingga jumlah data efektifnya bisa lebih kecil.';
            $top = array_slice($missingByColumn, 0, 3, true);
            foreach ($top as $name => $count) {
                $share = $filtered > 0 ? $count / $filtered * 100 : 0.0;
                $items[] = $name.': '.number_format($count).' sel kosong ('.$this->n($share, 1).'% dari baris)';
            }
            if ($top !== []) {
                $firstName = (string) array_key_first($top);
                $firstShare = $filtered > 0 ? reset($top) / $filtered * 100 : 0.0;
                if ($firstShare >= 30) {
                    $p[] = "Kolom {$firstName} kosong di sekitar ".$this->n($firstShare, 0).'% baris. Pertimbangkan apakah kolom itu layak dipakai, atau lengkapi dulu datanya di menu Atur data.';
                }
            }
        }
        $out[] = $this->section('Kelengkapan data', $p, $items);

        // 3) Jenis variabel dan implikasinya
        $p = ["Dataset punya {$variables} variabel: {$numeric} numerik dan {$categorical} kategorik."];
        if ($numeric === 0) {
            $p[] = 'Tanpa variabel numerik, statistik deskriptif angka, histogram, scatter plot, uji beda rata-rata, dan korelasi tidak dapat dipakai. Cek tipe variabel di menu Atur variabel bila ada kolom angka yang terbaca sebagai teks.';
        } elseif ($categorical === 0) {
            $p[] = 'Tanpa variabel kategorik, Anda belum bisa membandingkan kelompok (t-test independen, ANOVA) maupun memakai analisis loglinear.';
        } elseif ($numeric >= 2 && $categorical >= 1) {
            $p[] = 'Kombinasi ini memungkinkan semua jenis analisis: ringkasan angka, perbandingan kelompok, korelasi antar variabel angka, dan hubungan antar kategori.';
        } else {
            $p[] = 'Dengan satu variabel numerik, uji korelasi dan paired t-test belum bisa dijalankan (butuh minimal dua variabel numerik).';
        }
        $out[] = $this->section('Jenis variabel', $p);

        return $this->clean($out);
    }

    // ================================================================== Statistik

    /**
     * Penjelasan satu variabel numerik (variabel yang sedang dipilih di bagian Statistik).
     *
     * @param  array<string, mixed>  $s  hasil StatisticsCalculator::describe
     * @return array<int, array<string, mixed>>
     */
    public function variable(string $name, array $s): array
    {
        if (($s['n'] ?? 0) < 1 || $s['mean'] === null) {
            return [];
        }

        $n = (int) $s['n'];
        $mean = (float) $s['mean'];
        $median = (float) $s['median'];
        $sd = $s['std_dev'];
        $out = [];

        // Pusat data
        $p = ["Rata-rata {$name} adalah ".$this->n($mean).' dan mediannya '.$this->n($median).'.'];
        if ($sd !== null && $sd > 0) {
            $sk = 3 * ($mean - $median) / $sd;
            if (abs($sk) < 0.2) {
                $p[] = 'Keduanya hampir sama, tanda sebaran data cukup simetris: nilai di atas dan di bawah pusat kurang lebih seimbang, sehingga rata-rata bisa dipercaya sebagai gambaran nilai tipikal.';
            } elseif ($sk > 0) {
                $p[] = 'Rata-rata lebih besar daripada median, artinya ada sejumlah nilai tinggi yang menarik rata-rata ke atas (data condong ke kanan). Untuk menggambarkan nilai yang "biasa", median ('.$this->n($median).') lebih mewakili.';
            } else {
                $p[] = 'Rata-rata lebih kecil daripada median, artinya ada sejumlah nilai rendah yang menarik rata-rata ke bawah (data condong ke kiri). Untuk menggambarkan nilai yang "biasa", median ('.$this->n($median).') lebih mewakili.';
            }
        } else {
            $p[] = 'Semua nilai sama atau datanya terlalu sedikit untuk menilai kemiringan.';
        }
        $out[] = $this->section('Pusat data', $p);

        // Sebaran
        $p = [];
        if ($sd !== null && $sd > 0) {
            $p[] = 'Simpangan baku '.$this->n($sd, 3).' menunjukkan seberapa jauh nilai-nilai rata-rata menyebar dari rata-ratanya. Rentang nilai '.$this->n((float) $s['min']).' sampai '.$this->n((float) $s['max']).' (selisih '.$this->n((float) $s['range']).').';
            if (abs($mean) > 1e-9) {
                $cv = $sd / abs($mean) * 100;
                $cvText = match (true) {
                    $cv < 15 => 'rendah, nilai-nilainya relatif seragam',
                    $cv < 30 => 'sedang',
                    default => 'tinggi, nilai-nilainya sangat beragam antar individu',
                };
                $p[] = 'Koefisien variasi (simpangan baku ÷ rata-rata) sekitar '.$this->n($cv, 0).'%, tergolong '.$cvText.'.';
            }
            if ($n >= 2) {
                $p[] = 'Bila data berbentuk lonceng, sekitar 68% nilai berada di antara '.$this->n($mean - $sd).' dan '.$this->n($mean + $sd).' (rata-rata ± 1 simpangan baku).';
            }

            $zMax = ((float) $s['max'] - $mean) / $sd;
            $zMin = ($mean - (float) $s['min']) / $sd;
            if ($zMax > 3) {
                $p[] = 'Nilai maksimum '.$this->n((float) $s['max']).' berjarak '.$this->n($zMax, 1).' simpangan baku di atas rata-rata; ini kandidat pencilan (outlier). Periksa apakah salah input atau memang kasus ekstrem.';
            }
            if ($zMin > 3) {
                $p[] = 'Nilai minimum '.$this->n((float) $s['min']).' berjarak '.$this->n($zMin, 1).' simpangan baku di bawah rata-rata; ini kandidat pencilan (outlier). Periksa apakah salah input atau memang kasus ekstrem.';
            }
        } else {
            $p[] = $n < 2
                ? 'Data baru '.$n.' nilai sehingga sebaran belum dapat dihitung.'
                : 'Semua nilai identik ('.$this->n($mean).'), jadi tidak ada sebaran. Variabel seperti ini tidak dapat dipakai dalam uji beda rata-rata maupun korelasi.';
        }
        $out[] = $this->section('Sebaran data', $p);

        // Modus
        $modes = $s['modes'] ?? [];
        $p = [];
        if ($modes === []) {
            $p[] = 'Tidak ada nilai yang berulang, wajar untuk data yang berupa pengukuran halus (misalnya desimal), sehingga modus tidak informatif.';
        } elseif (count($modes) === 1) {
            $p[] = 'Nilai yang paling sering muncul adalah '.$this->n((float) $modes[0]).'.'
                .(abs((float) $modes[0] - $mean) <= ($sd ?? 0) * 0.25 ? ' Letaknya dekat rata-rata, memperkuat gambaran bahwa nilai tipikal berada di sekitar situ.' : ' Letaknya cukup jauh dari rata-rata, jadi nilai yang paling sering muncul tidak sama dengan nilai "rata-rata".');
        } else {
            $p[] = 'Ada '.count($modes).' nilai yang sama-sama paling sering muncul ('.implode(', ', array_map(fn ($m) => $this->n((float) $m), array_slice($modes, 0, 4))).(count($modes) > 4 ? ', …' : '').'), jadi modus kurang bisa dijadikan patokan tunggal.';
        }
        $out[] = $this->section('Nilai yang paling sering muncul', $p);

        // Catatan jumlah data
        $out[] = $this->section('Catatan', [$this->sampleSizeComment($n, $name)]);

        return $this->clean($out);
    }

    /**
     * Ringkasan perbandingan seluruh variabel numerik (untuk tabel "Statistik semua variabel numerik").
     *
     * @param  array<int, array{column: object, stats: array<string, mixed>}>  $stats
     * @return array<int, array<string, mixed>>
     */
    public function statsOverview(array $stats): array
    {
        $rows = [];
        foreach ($stats as $entry) {
            $s = $entry['stats'];
            if (($s['n'] ?? 0) < 1 || $s['mean'] === null) {
                continue;
            }
            $rows[] = ['name' => $entry['column']->column_name] + $s;
        }
        if ($rows === []) {
            return [];
        }

        $items = [];
        foreach (array_slice($rows, 0, 12) as $r) {
            $sd = $r['std_dev'];
            $bits = ['rata-rata '.$this->n((float) $r['mean']).', median '.$this->n((float) $r['median'])];
            if ($sd !== null && $sd > 0) {
                $sk = 3 * ((float) $r['mean'] - (float) $r['median']) / $sd;
                $bits[] = abs($sk) < 0.2 ? 'sebaran simetris' : ($sk > 0 ? 'condong ke kanan' : 'condong ke kiri');
                if (abs((float) $r['mean']) > 1e-9) {
                    $cv = $sd / abs((float) $r['mean']) * 100;
                    $bits[] = 'variasi '.($cv < 15 ? 'rendah' : ($cv < 30 ? 'sedang' : 'tinggi')).' (CV '.$this->n($cv, 0).'%)';
                }
                if ((((float) $r['max'] - (float) $r['mean']) / $sd > 3) || (((float) $r['mean'] - (float) $r['min']) / $sd > 3)) {
                    $bits[] = 'ada kandidat pencilan';
                }
            } else {
                $bits[] = 'tidak bervariasi';
            }
            $bits[] = 'n = '.number_format((int) $r['n']);
            $items[] = $r['name'].': '.implode('; ', $bits).'.';
        }

        $p = [];
        if (count($rows) >= 2) {
            $usable = array_values(array_filter($rows, fn ($r) => $r['std_dev'] !== null && abs((float) $r['mean']) > 1e-9));
            if (count($usable) >= 2) {
                usort($usable, fn ($a, $b) => ($b['std_dev'] / abs((float) $b['mean'])) <=> ($a['std_dev'] / abs((float) $a['mean'])));
                $most = $usable[0];
                $least = $usable[count($usable) - 1];
                $p[] = 'Dibandingkan dengan ukuran relatifnya (koefisien variasi), '.$most['name'].' paling beragam ('.$this->n($most['std_dev'] / abs((float) $most['mean']) * 100, 0).'%), sedangkan '
                    .$least['name'].' paling seragam ('.$this->n($least['std_dev'] / abs((float) $least['mean']) * 100, 0).'%).';
            }
            $nMin = min(array_column($rows, 'n'));
            $nMax = max(array_column($rows, 'n'));
            if ($nMin !== $nMax) {
                $p[] = 'Jumlah data (N) tiap variabel berbeda, dari '.number_format((int) $nMin).' sampai '.number_format((int) $nMax).', karena sel kosong. Hati-hati membandingkan variabel yang N-nya berbeda jauh.';
            }
            $p[] = 'Rata-rata antar variabel tidak bisa dibandingkan langsung bila satuannya berbeda; bandingkan lewat koefisien variasi atau gunakan uji statistik.';
        }

        return $this->clean([$this->section('Membaca tabel ini', $p, $items)]);
    }

    // ================================================================== Grafik

    /**
     * @param  array{labels: array<int, string>, counts: array<int, int>}  $hist
     * @param  array<string, mixed>|null  $s  hasil describe untuk variabel yang sama
     * @return array<int, array<string, mixed>>
     */
    public function histogram(string $name, array $hist, ?array $s): array
    {
        $counts = array_values($hist['counts'] ?? []);
        $labels = array_values($hist['labels'] ?? []);
        $total = array_sum($counts);
        if ($counts === [] || $total <= 0) {
            return [];
        }

        $bins = count($counts);
        $peak = max($counts);
        $peakIdx = (int) array_search($peak, $counts, true);
        $p = [];

        if ($bins === 1) {
            return $this->clean([$this->section('Cara membaca', ["Seluruh {$total} nilai {$name} jatuh pada satu kelompok ({$labels[0]}), sehingga tidak ada bentuk sebaran yang bisa dibaca."])]);
        }

        $peakShare = $peak / $total * 100;
        $p[] = "Batang tertinggi ada pada kelompok {$labels[$peakIdx]} dengan {$peak} data (".$this->n($peakShare, 0).'% dari seluruh nilai). Itu adalah rentang nilai '.$name.' yang paling banyak muncul.';

        // Bentuk: posisi puncak dan ekor
        $pos = $peakIdx / max(1, $bins - 1);
        $left = array_sum(array_slice($counts, 0, (int) floor($bins / 2)));
        $right = array_sum(array_slice($counts, (int) ceil($bins / 2)));
        if ($pos < 0.34 && $right > $left) {
            $p[] = 'Puncak berada di sisi kiri dengan ekor memanjang ke kanan: kebanyakan nilai rendah dan hanya sedikit yang tinggi (condong ke kanan).';
        } elseif ($pos > 0.66 && $left > $right) {
            $p[] = 'Puncak berada di sisi kanan dengan ekor memanjang ke kiri: kebanyakan nilai tinggi dan hanya sedikit yang rendah (condong ke kiri).';
        } else {
            $p[] = 'Puncak berada di sekitar tengah dan kedua sisi menurun kurang lebih seimbang, bentuk yang mendekati simetris/lonceng.';
        }

        // Puncak ganda
        $peaks = 0;
        for ($i = 0; $i < $bins; $i++) {
            $prev = $counts[$i - 1] ?? -1;
            $next = $counts[$i + 1] ?? -1;
            if ($counts[$i] >= 0.6 * $peak && $counts[$i] > $prev && $counts[$i] >= $next) {
                $peaks++;
            }
        }
        if ($peaks >= 2 && $bins >= 6) {
            $p[] = 'Terlihat lebih dari satu puncak. Ini dapat berarti data berasal dari dua kelompok berbeda yang tercampur (misalnya laki-laki dan perempuan, atau dua angkatan). Pertimbangkan membandingkannya per kelompok.';
        }

        if ($s !== null && ($s['std_dev'] ?? null) !== null && $s['std_dev'] > 0 && $s['mean'] !== null) {
            $sk = 3 * ($s['mean'] - $s['median']) / $s['std_dev'];
            $consistent = abs($sk) < 0.2 ? 'simetris' : ($sk > 0 ? 'condong ke kanan' : 'condong ke kiri');
            $p[] = 'Selaras dengan statistik: selisih rata-rata ('.$this->n($s['mean']).') dan median ('.$this->n($s['median']).') mengindikasikan data '.$consistent.'.';
        }

        $p[] = 'Histogram dibuat dengan membagi rentang nilai menjadi '.$bins.' kelompok sama lebar; tinggi batang = jumlah data pada kelompok itu.';

        return $this->clean([$this->section('Cara membaca grafik ini', $p)]);
    }

    /**
     * @param  array<int, array{label: string, count: int, percent: float}>  $items
     * @return array<int, array<string, mixed>>
     */
    public function bar(string $name, array $items): array
    {
        $items = array_values($items);
        $k = count($items);
        if ($k === 0) {
            return [];
        }

        $real = array_values(array_filter($items, fn ($i) => $i['label'] !== 'Lainnya'));
        $hasOther = count($real) !== $k;
        $top = $real[0] ?? $items[0];
        $p = [];

        $p[] = "Kategori terbanyak pada {$name} adalah {$top['label']} dengan ".number_format($top['count']).' data ('.$this->n((float) $top['percent'], 1).'%).';

        if ($k >= 2) {
            $last = $real !== [] ? $real[count($real) - 1] : $items[$k - 1];
            if ($last['label'] !== $top['label']) {
                $p[] = "Yang paling sedikit adalah {$last['label']} dengan ".number_format($last['count']).' data ('.$this->n((float) $last['percent'], 1).'%).';
                if ($last['count'] > 0 && $top['count'] / $last['count'] >= 2) {
                    $p[] = 'Kategori terbanyak sekitar '.$this->n($top['count'] / $last['count'], 1).' kali lebih besar dari yang tersedikit, jadi komposisinya tidak seimbang.';
                }
            }
        }

        if ($top['percent'] >= 60) {
            $p[] = 'Satu kategori mendominasi lebih dari separuh data. Bila variabel ini dipakai untuk membandingkan kelompok, kelompok kecilnya mungkin terlalu sedikit untuk memberi hasil yang stabil.';
        } elseif (count($real) >= 2 && ($real[0]['percent'] - $real[count($real) - 1]['percent']) < 10) {
            $p[] = 'Selisih antar kategori kecil sehingga komposisinya relatif merata.';
        }

        $small = array_filter($real, fn ($i) => $i['percent'] < 5);
        if ($small !== []) {
            $p[] = count($small).' kategori berisi kurang dari 5% data. Kategori sekecil ini sering sebaiknya digabung atau dikecualikan sebelum diuji (terutama pada analisis loglinear).';
        }
        if ($hasOther) {
            $p[] = 'Kategori "Lainnya" adalah gabungan kategori kecil yang tidak ditampilkan satu per satu agar grafik tetap terbaca.';
        }

        return $this->clean([$this->section('Cara membaca grafik ini', $p)]);
    }

    /**
     * @param  array<int, array{label: string, count: int, percent: float}>  $items
     * @return array<int, array<string, mixed>>
     */
    public function pie(string $name, array $items): array
    {
        $items = array_values($items);
        if ($items === []) {
            return [];
        }

        $first = $items[0];
        $p = [];
        $share = (float) $first['percent'];
        $frac = match (true) {
            $share >= 90 => 'hampir seluruh lingkaran',
            $share >= 60 => 'lebih dari separuh lingkaran',
            $share >= 45 => 'sekitar setengah lingkaran',
            $share >= 30 => 'sekitar sepertiga lingkaran',
            $share >= 20 => 'sekitar seperlima sampai seperempat lingkaran',
            default => 'bagian yang relatif kecil dari lingkaran',
        };
        $p[] = "Irisan terbesar adalah {$first['label']}, mencakup {$this->n($share, 1)}% atau {$frac}.";

        if (count($items) >= 2) {
            $second = $items[1];
            $two = $share + (float) $second['percent'];
            $p[] = "Dua irisan teratas ({$first['label']} dan {$second['label']}) bersama-sama mencakup {$this->n($two, 1)}% data.";
        }

        if (count($items) >= 7) {
            $p[] = 'Irisannya cukup banyak ('.count($items).'), sehingga perbedaan ukuran antar irisan kecil sulit dibandingkan; gunakan bar chart di sebelahnya untuk perbandingan yang lebih teliti.';
        } elseif (count($items) === 2) {
            $p[] = 'Hanya ada dua irisan, jadi pie chart ini pada dasarnya menampilkan perbandingan proporsi satu terhadap yang lain.';
        }
        $p[] = 'Pie chart menunjukkan proporsi terhadap keseluruhan (jumlah semua irisan = 100%) pada variabel '.$name.', bukan jumlah mutlak.';

        return $this->clean([$this->section('Cara membaca grafik ini', $p)]);
    }

    /**
     * @param  array{x: string, y: string, n: int, r: ?float, sampled: bool}  $sc
     * @return array<int, array<string, mixed>>
     */
    public function scatter(array $sc): array
    {
        $r = $sc['r'] ?? null;
        $n = (int) ($sc['n'] ?? 0);
        $x = $sc['x'];
        $y = $sc['y'];

        if ($r === null || $n < 3) {
            return $this->clean([$this->section('Cara membaca grafik ini', [
                "Korelasi {$x} dan {$y} belum dapat dihitung karena datanya kurang dari 3 pasangan atau salah satu variabel tidak bervariasi.",
            ])]);
        }

        $a = abs($r);
        $strength = $this->strength($r);
        $p = [];
        $p[] = "Setiap titik adalah satu baris data. Koefisien korelasi Pearson r = {$this->n($r, 3)} menunjukkan hubungan linear {$strength}"
            .($a >= 0.1 ? ($r > 0 ? ' dan searah (positif)' : ' dan berlawanan arah (negatif)') : '').'.';

        if ($a >= 0.1) {
            $p[] = $r > 0
                ? "Artinya, makin besar {$x}, nilai {$y} cenderung ikut naik."
                : "Artinya, makin besar {$x}, nilai {$y} cenderung turun.";
            $p[] = 'Kuadrat korelasi (r² = '.$this->n($r * $r, 3).') berarti sekitar '.$this->n($r * $r * 100, 0)."% variasi {$y} berjalan bersama variasi {$x}; sisanya ".$this->n((1 - $r * $r) * 100, 0).'% terkait faktor lain.';
        } else {
            $p[] = "Titik-titik hampir tidak membentuk pola garis, jadi {$x} praktis tidak membantu menebak {$y} secara linear.";
        }

        $pv = $a >= 1 ? 0.0 : CompareMeansCalculator::tTwoTailedP($r * sqrt(($n - 2) / (1 - $r * $r)), $n - 2);
        $p[] = 'Pada n = '.number_format($n).', korelasi ini '.($pv < 0.05 ? 'signifikan' : 'tidak signifikan').' pada α = 0,05 ('.$this->pText($pv).')'
            .($pv < 0.05 && $a < 0.2 ? '; signifikan terutama karena datanya banyak, sedangkan hubungannya sendiri sangat lemah.' : '.')
            .($pv >= 0.05 && $a >= 0.3 ? ' Korelasinya tidak kecil, tetapi jumlah data terlalu sedikit untuk memastikannya.' : '');

        if ($n < 10) {
            $p[] = 'Jumlah pasangan data sangat sedikit sehingga satu atau dua titik saja dapat mengubah r secara drastis.';
        }
        $p[] = 'r hanya mengukur hubungan garis lurus: pola melengkung bisa tetap menghasilkan r mendekati 0. Korelasi juga bukan bukti sebab-akibat. Lihat sebaran titiknya, bukan hanya angka r.';
        if (! empty($sc['sampled'])) {
            $p[] = 'Titik yang digambar adalah sampel dari seluruh data agar grafik tetap ringan; nilai r dihitung dari semua data.';
        }

        return $this->clean([$this->section('Cara membaca grafik ini', $p)]);
    }

    // ================================================================== Compare Means

    /**
     * @param  array<string, mixed>  $r  hasil CompareMeansCalculator::oneSample
     * @return array<int, array<string, mixed>>
     */
    public function oneSample(string $name, float $mu, array $r, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $d = $r['desc'];
        $n = (int) $d['n'];
        $sig = $r['p2'] < $alpha;
        $mu0 = $this->n($mu, 4);
        $absDiff = abs($r['diff']);
        $dir = $r['diff'] >= 0 ? 'lebih tinggi' : 'lebih rendah';
        $ciLo = $mu + $r['ci'][0];
        $ciHi = $mu + $r['ci'][1];
        $effect = abs($r['cohen_d']);

        // 1) Yang dibandingkan
        $p = ["Dari {$n} data, rata-rata {$name} adalah {$this->n($d['mean'])} (simpangan baku {$this->n($d['sd'], 3)}). Angka ini {$dir} {$this->n($absDiff, 3)} dibanding nilai uji {$mu0}"
            .(abs($mu) > 1e-9 ? ', atau sekitar '.$this->n($absDiff / abs($mu) * 100, 1).'% '.$dir.'.' : '.')];
        $s1 = $this->section('Apa yang dibandingkan', $p);

        // 2) Mengapa hasilnya begitu
        $p = [];
        $p[] = "Uji t membagi selisih ({$this->n($r['diff'], 3)}) dengan kesalahan baku rata-rata ({$this->n($d['se'], 3)}) sehingga diperoleh t = {$this->n($r['t'], 3)}. "
            ."Artinya selisih itu setara {$this->n(abs($r['t']), 2)} kali kesalahan baku. Dengan df = {$r['df']}, peluang memperoleh selisih sebesar ini (atau lebih) bila rata-rata populasi sebenarnya {$mu0} adalah {$this->pText($r['p2'])}.";
        if ($sig) {
            $p[] = "Peluang itu lebih kecil dari α ({$this->alphaText($conf)}), jadi selisihnya terlalu besar untuk dianggap kebetulan semata dan H0 ditolak.";
            $p[] = $effect < 0.2
                ? "Namun perhatikan: selisihnya sangat kecil dibanding sebaran data (d = {$this->n($effect, 2)}). Hasil menjadi signifikan terutama karena datanya cukup banyak (n = {$n}), bukan karena selisihnya besar."
                : "Selisihnya cukup besar dibanding sebaran data (simpangan baku {$this->n($d['sd'], 2)}), sehingga mudah dibedakan dari fluktuasi acak.";
            if ($r['p2'] > $alpha / 2) {
                $p[] = 'Nilai p hanya sedikit di bawah α, jadi kesimpulan ini belum sangat kuat; hasil bisa berubah bila data bertambah atau tingkat kepercayaan dinaikkan.';
            }
        } else {
            $p[] = "Peluang itu tidak lebih kecil dari α ({$this->alphaText($conf)}), jadi selisih yang teramati masih wajar terjadi karena variasi acak dan H0 tidak ditolak.";
            if ($effect >= 0.5) {
                $p[] = "Padahal selisihnya tidak kecil (d = {$this->n($effect, 2)}). Penyebabnya jumlah data hanya {$n}, sehingga kesalahan baku ({$this->n($d['se'], 3)}) besar dan uji kurang peka. Menambah data berpeluang mengubah hasil.";
            } elseif ($effect < 0.2) {
                $p[] = "Selisihnya memang sangat kecil dibanding sebaran data (simpangan baku {$this->n($d['sd'], 2)}), jadi wajar bila tidak terdeteksi.";
            } else {
                $p[] = "Selisihnya ada, tetapi masih bisa dijelaskan oleh keragaman alami data (simpangan baku {$this->n($d['sd'], 2)}) pada sampel sebesar {$n}.";
            }
            if ($r['p2'] < 2 * $alpha) {
                $p[] = 'Nilai p mendekati batas α, jadi ini bukan bukti kuat bahwa tidak ada perbedaan; hanya saja bukti yang ada belum cukup.';
            }
        }
        $s2 = $this->section($sig ? 'Mengapa hasilnya signifikan' : 'Mengapa hasilnya tidak signifikan', $p);

        // 3) Selang kepercayaan
        $p = ["Dengan keyakinan {$conf}%, rata-rata populasi {$name} diperkirakan berada di antara {$this->n($ciLo, 3)} dan {$this->n($ciHi, 3)}. "
            ."Nilai uji {$mu0} ".($sig
                ? 'berada di luar rentang ini, sejalan dengan keputusan menolak H0.'
                : 'berada di dalam rentang ini, sejalan dengan keputusan tidak menolak H0: nilai itu masih termasuk nilai yang masuk akal bagi rata-rata populasi.')];
        if ($n < 30) {
            $p[] = 'Rentangnya relatif lebar karena data masih sedikit; semakin banyak data, estimasi rata-rata makin presisi.';
        }
        $s3 = $this->section('Rentang rata-rata yang masuk akal', $p);

        // 4) Besar efek
        $p = ["Cohen's d = {$this->n($r['cohen_d'], 3)} ({$this->cohenLabel($effect)}): selisih rata-rata setara {$this->n($effect, 2)} simpangan baku."];
        $p[] = $sig && $effect < 0.2
            ? 'Signifikan secara statistik tidak otomatis penting secara praktis; di sini selisihnya nyaris tidak berarti di dunia nyata.'
            : ($sig ? 'Selisih ini bukan hanya nyata secara statistik, tetapi juga cukup berarti secara praktis.' : 'Ukuran efek ini membantu menilai apakah perlu mengumpulkan data tambahan.');
        $s4 = $this->section('Seberapa besar bedanya', $p);

        // 5) Catatan
        $p = [$n < 30
            ? "Dengan n = {$n} (< 30), uji t bergantung pada asumsi bahwa data kira-kira berdistribusi normal; cek histogram {$name} sebelum mempercayai hasil ini."
            : "Dengan n = {$n} (≥ 30), uji t cukup tahan terhadap penyimpangan dari distribusi normal."];
        $p[] = "Sig. 1-tailed ({$this->pText($r['p1'])}) hanya patut dipakai bila arah perbedaan sudah ditetapkan sebelum melihat data; bila tidak, gunakan Sig. 2-tailed.";
        $s5 = $this->section('Hal yang perlu diperhatikan', $p);

        return $this->clean([$s1, $s2, $s3, $s4, $s5]);
    }

    /**
     * @param  array<string, mixed>  $r  hasil CompareMeansCalculator::independent
     * @return array<int, array<string, mixed>>
     */
    public function independent(string $dep, string $groupVar, string $g1, string $g2, array $r, int $conf, bool $useWelch): array
    {
        $alpha = 1 - $conf / 100;
        $a = $r['g1'];
        $b = $r['g2'];
        $main = $useWelch ? $r['welch'] : $r['pooled'];
        $sig = $main['p2'] < $alpha;
        $effect = abs($r['cohen_d']);
        $higher = $a['mean'] >= $b['mean'] ? $g1 : $g2;
        $lower = $a['mean'] >= $b['mean'] ? $g2 : $g1;
        $hiMean = max($a['mean'], $b['mean']);
        $loMean = min($a['mean'], $b['mean']);
        $absDiff = abs($a['mean'] - $b['mean']);

        // 1) Perbandingan
        $p = ["Pada {$dep}, kelompok {$g1} (n = {$a['n']}) memiliki rata-rata {$this->n($a['mean'])} dan kelompok {$g2} (n = {$b['n']}) memiliki rata-rata {$this->n($b['mean'])}. "
            ."Kelompok {$higher} lebih tinggi {$this->n($absDiff, 3)}"
            .(abs($loMean) > 1e-9 ? ' (sekitar '.$this->n($absDiff / abs($loMean) * 100, 1)."% di atas kelompok {$lower})." : '.')];
        $s1 = $this->section('Perbandingan kedua kelompok', $p);

        // 2) Memilih baris
        $lev = $r['levene'];
        $sdRatio = ($a['sd'] > 0 && $b['sd'] > 0) ? max($a['sd'], $b['sd']) / min($a['sd'], $b['sd']) : null;
        if ($lev === null) {
            $p = ['Uji Levene tidak dapat dihitung, sehingga baris "Equal variances assumed" dipakai sebagai acuan.'];
        } elseif ($useWelch) {
            $p = ["Uji Levene signifikan ({$this->pText($lev['p'])} < {$this->alphaText($conf)}): sebaran {$dep} kedua kelompok berbeda nyata (simpangan baku {$this->n($a['sd'], 2)} vs {$this->n($b['sd'], 2)}). Karena itu dipakai baris \"Equal variances not assumed\" (Welch), yang tidak mengandalkan varians sama."];
        } else {
            $p = ["Uji Levene tidak signifikan ({$this->pText($lev['p'])} ≥ {$this->alphaText($conf)}): sebaran kedua kelompok cukup mirip (simpangan baku {$this->n($a['sd'], 2)} vs {$this->n($b['sd'], 2)}). Karena itu dipakai baris \"Equal variances assumed\"."];
        }
        if ($sdRatio !== null && $sdRatio >= 2 && ! $useWelch) {
            $p[] = 'Simpangan baku salah satu kelompok lebih dari dua kali yang lain; sebagai pembanding, tengok juga baris Welch.';
        }
        $s2 = $this->section('Baris tabel mana yang dipakai', $p);

        // 3) Mengapa begitu
        $p = [];
        $p[] = "Uji t membagi selisih rata-rata ({$this->n($main['diff'], 3)}) dengan kesalahan baku selisih ({$this->n($main['se'], 3)}) menghasilkan t = {$this->n($main['t'], 3)} (df = {$this->n($main['df'], 1)}), dengan {$this->pText($main['p2'])}.";
        if ($sig) {
            $p[] = "Karena p lebih kecil dari α ({$this->alphaText($conf)}), perbedaan rata-rata {$dep} antara {$g1} dan {$g2} dianggap nyata, bukan sekadar kebetulan pengambilan sampel.";
            $p[] = $effect < 0.2
                ? "Meski signifikan, selisihnya sangat kecil dibanding sebaran data (d = {$this->n($effect, 2)}); signifikansinya banyak ditopang jumlah data ({$a['n']} dan {$b['n']})."
                : "Selisih rata-rata cukup besar dibanding sebaran di dalam tiap kelompok, sehingga kedua kelompok dapat dibedakan.";
            if ($main['p2'] > $alpha / 2) {
                $p[] = 'Nilai p hanya sedikit di bawah α, sehingga kesimpulannya belum sangat kuat.';
            }
        } else {
            $p[] = "Karena p tidak lebih kecil dari α ({$this->alphaText($conf)}), selisih yang terlihat masih bisa terjadi hanya karena variasi acak, sehingga belum cukup bukti bahwa rata-rata {$dep} kedua kelompok berbeda.";
            if ($effect >= 0.5) {
                $p[] = "Selisihnya sebenarnya tidak kecil (d = {$this->n($effect, 2)}), tetapi data per kelompok sedikit ({$a['n']} dan {$b['n']}) sehingga kesalahan baku besar. Hasil bisa berubah bila data ditambah.";
            } elseif ($effect < 0.2) {
                $p[] = "Selisihnya memang sangat kecil dibanding keragaman data (d = {$this->n($effect, 2)}).";
            } else {
                $p[] = "Keragaman nilai di dalam masing-masing kelompok (simpangan baku {$this->n($a['sd'], 2)} dan {$this->n($b['sd'], 2)}) cukup besar sehingga menutupi selisih rata-ratanya.";
            }
            if ($main['p2'] < 2 * $alpha) {
                $p[] = 'Nilai p mendekati batas α, jadi bukti yang ada belum cukup tetapi tidak bisa dibilang tidak ada perbedaan.';
            }
        }
        $s3 = $this->section($sig ? 'Mengapa hasilnya signifikan' : 'Mengapa hasilnya tidak signifikan', $p);

        // 4) CI + efek
        $p = ["Dengan keyakinan {$conf}%, selisih rata-rata ({$g1} − {$g2}) berada di antara {$this->n($main['ci'][0], 3)} dan {$this->n($main['ci'][1], 3)}. "
            .($sig
                ? 'Rentang ini tidak melewati 0, konsisten dengan adanya perbedaan.'
                : 'Rentang ini melewati 0, artinya selisih nol masih termasuk kemungkinan yang masuk akal.')];
        $p[] = "Cohen's d = {$this->n($r['cohen_d'], 3)} ({$this->cohenLabel($effect)}): selisih kedua kelompok setara {$this->n($effect, 2)} simpangan baku gabungan.";
        $s4 = $this->section('Rentang selisih dan besar efek', $p);

        // 5) Catatan
        $p = [];
        $minN = min($a['n'], $b['n']);
        $maxN = max($a['n'], $b['n']);
        if ($minN < 15) {
            $p[] = "Salah satu kelompok hanya {$minN} data, sehingga hasil sensitif terhadap asumsi normalitas dan pencilan.";
        }
        if ($minN > 0 && $maxN / $minN >= 2) {
            $p[] = "Ukuran kedua kelompok timpang ({$a['n']} vs {$b['n']}); ini membuat uji kurang efisien dan lebih bergantung pada asumsi varians sama.";
        }
        if ($p === []) {
            $p[] = "Ukuran kelompok ({$a['n']} dan {$b['n']}) cukup memadai dan tidak terlalu timpang, sehingga hasil uji relatif stabil.";
        }
        $s5 = $this->section('Hal yang perlu diperhatikan', $p);

        return $this->clean([$s1, $s2, $s3, $s4, $s5]);
    }

    /**
     * @param  array<string, mixed>  $r  hasil CompareMeansCalculator::paired
     * @return array<int, array<string, mixed>>
     */
    public function paired(string $nameA, string $nameB, array $r, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $sig = $r['p2'] < $alpha;
        $n = (int) $r['a']['n'];
        $dd = $r['diff'];
        $effect = abs($r['cohen_dz']);
        $up = $dd['mean'] >= 0;

        // 1) Perbandingan
        $p = ["Dari {$n} pasangan lengkap, rata-rata {$nameA} adalah {$this->n($r['a']['mean'])} dan rata-rata {$nameB} adalah {$this->n($r['b']['mean'])}. "
            ."Rata-rata selisih ({$nameA} − {$nameB}) = {$this->n($dd['mean'], 3)}, artinya {$nameA} rata-rata ".($up ? 'lebih tinggi' : 'lebih rendah')." {$this->n(abs($dd['mean']), 3)} daripada {$nameB} pada subjek yang sama."];
        if (abs($r['b']['mean']) > 1e-9) {
            $p[0] .= ' Itu sekitar '.$this->n(abs($dd['mean']) / abs($r['b']['mean']) * 100, 1)."% dari rata-rata {$nameB}.";
        }
        $s1 = $this->section('Apa yang dibandingkan', $p);

        // 2) Korelasi pasangan
        $rr = $r['r'];
        $p = [];
        if ($rr === null) {
            $p[] = 'Korelasi antar pasangan tidak dapat dihitung.';
        } else {
            $p[] = "Korelasi antara {$nameA} dan {$nameB} adalah {$this->n($rr, 3)} ({$this->strength($rr)}"
                .($r['r_p'] !== null ? ", {$this->pText($r['r_p'])}" : '').').';
            if ($rr >= 0.5) {
                $p[] = "Karena skor kedua pengukuran cukup searah, perbedaan antar individu saling meniadakan dan simpangan baku selisih ({$this->n($dd['sd'], 3)}) menjadi kecil. Inilah keunggulan uji berpasangan: lebih peka mendeteksi perubahan pada subjek yang sama.";
            } elseif ($rr < 0.2) {
                $p[] = 'Korelasi yang lemah berarti pemasangan data tidak banyak membantu menekan variasi antar individu, sehingga keunggulan uji berpasangan terbatas.';
            }
        }
        $s2 = $this->section('Keterkaitan kedua pengukuran', $p);

        // 3) Mengapa begitu
        $p = ["Uji t membagi rata-rata selisih ({$this->n($dd['mean'], 3)}) dengan kesalahan baku selisih ({$this->n($dd['se'], 3)}) sehingga t = {$this->n($r['t'], 3)} (df = {$r['df']}), {$this->pText($r['p2'])}."];
        if ($sig) {
            $p[] = "Karena p lebih kecil dari α ({$this->alphaText($conf)}), perubahan/perbedaan antara {$nameA} dan {$nameB} dianggap nyata, bukan kebetulan.";
            $p[] = $effect < 0.2
                ? "Besarnya kecil (dz = {$this->n($effect, 2)}); signifikansi banyak ditopang jumlah pasangan ({$n})."
                : "Selisihnya cukup konsisten di banyak subjek dibanding variasinya (simpangan baku selisih {$this->n($dd['sd'], 3)}).";
            if ($r['p2'] > $alpha / 2) {
                $p[] = 'Nilai p hanya sedikit di bawah α, jadi kesimpulannya belum sangat kuat.';
            }
        } else {
            $p[] = "Karena p tidak lebih kecil dari α ({$this->alphaText($conf)}), selisih rata-rata yang teramati masih bisa muncul akibat variasi acak. Belum cukup bukti bahwa {$nameA} dan {$nameB} berbeda.";
            if ($effect >= 0.5) {
                $p[] = "Rata-rata selisihnya tidak kecil (dz = {$this->n($effect, 2)}) tetapi hanya {$n} pasangan sehingga uji kurang peka.";
            } elseif ($effect < 0.2) {
                $p[] = "Rata-rata selisihnya hampir nol dibanding variasi selisih antar subjek (dz = {$this->n($effect, 2)}).";
            } else {
                $p[] = "Arah selisih tidak cukup konsisten antar subjek (simpangan baku selisih {$this->n($dd['sd'], 3)}) sehingga rata-ratanya tidak menonjol.";
            }
            if ($r['p2'] < 2 * $alpha) {
                $p[] = 'Nilai p mendekati batas α; bukti yang ada belum cukup, bukan berarti tidak ada perbedaan.';
            }
        }
        $s3 = $this->section($sig ? 'Mengapa hasilnya signifikan' : 'Mengapa hasilnya tidak signifikan', $p);

        // 4) CI & efek
        $p = ["Dengan keyakinan {$conf}%, rata-rata selisih berada di antara {$this->n($r['ci'][0], 3)} dan {$this->n($r['ci'][1], 3)}. "
            .($sig ? 'Rentang tidak memuat 0, sejalan dengan hasil signifikan.' : 'Rentang memuat 0, jadi "tidak ada selisih" masih mungkin.')];
        $p[] = "Cohen's dz = {$this->n($r['cohen_dz'], 3)} ({$this->cohenLabel($effect)}).";
        $s4 = $this->section('Rentang selisih dan besar efek', $p);

        // 5) Catatan
        $p = [$n < 30
            ? "Dengan hanya {$n} pasangan, uji mengandalkan asumsi bahwa selisih pasangan berdistribusi kira-kira normal; periksa apakah ada pasangan dengan selisih ekstrem."
            : "Dengan {$n} pasangan, uji cukup tahan terhadap penyimpangan dari normal."];
        $s5 = $this->section('Hal yang perlu diperhatikan', $p);

        return $this->clean([$s1, $s2, $s3, $s4, $s5]);
    }

    /**
     * @param  array<string, mixed>  $r  hasil CompareMeansCalculator::anova
     * @return array<int, array<string, mixed>>
     */
    public function anova(string $dep, string $groupVar, array $r, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $c = $r['core'];
        $p0 = $c['p'] ?? 1.0;
        $sig = $p0 < $alpha;
        $desc = array_values($r['desc']);
        $k = (int) $r['k'];

        $byMean = $desc;
        usort($byMean, fn ($a, $b) => $b['mean'] <=> $a['mean']);
        $top = $byMean[0];
        $bottom = $byMean[count($byMean) - 1];

        // 1) Gambaran kelompok
        $p = ["{$k} kelompok {$groupVar} dibandingkan pada {$dep} (total {$r['n_total']} data). Rata-rata tertinggi ada pada kelompok {$top['label']} ({$this->n($top['mean'])}, n = {$top['n']}), terendah pada kelompok {$bottom['label']} ({$this->n($bottom['mean'])}, n = {$bottom['n']}); selisih keduanya {$this->n($top['mean'] - $bottom['mean'], 3)}."];
        $s1 = $this->section('Gambaran kelompok', $p);

        // 2) Mengapa begitu
        $p = [];
        if ($c['f'] !== null) {
            $p[] = "ANOVA membandingkan variasi ANTAR kelompok (mean square = {$this->n($c['ms_between'], 3)}) dengan variasi DI DALAM kelompok (mean square = {$this->n($c['ms_within'], 3)}). "
                ."Rasionya F = {$this->n($c['f'], 3)} (df = {$c['df_between']} dan {$c['df_within']}), {$this->pText($c['p'])}.";
        }
        if ($sig) {
            $p[] = "Variasi antar kelompok jauh melampaui variasi alami di dalam kelompok, dan p lebih kecil dari α ({$this->alphaText($conf)}), maka H0 ditolak: paling tidak satu pasang kelompok {$groupVar} memiliki rata-rata {$dep} yang berbeda.";
            if ($c['p'] > $alpha / 2) {
                $p[] = 'Nilai p hanya sedikit di bawah α sehingga kesimpulannya belum sangat kuat.';
            }
        } else {
            $p[] = "Perbedaan antar rata-rata kelompok (selisih terbesar {$this->n($top['mean'] - $bottom['mean'], 2)}) tidak lebih besar daripada yang bisa muncul akibat keragaman di dalam kelompok, dan p tidak lebih kecil dari α ({$this->alphaText($conf)}), maka H0 tidak ditolak.";
            if ($c['p'] < 2 * $alpha) {
                $p[] = 'Nilai p mendekati batas α; bukti yang ada belum cukup, bukan berarti tidak ada perbedaan.';
            }
        }
        $s2 = $this->section($sig ? 'Mengapa hasilnya signifikan' : 'Mengapa hasilnya tidak signifikan', $p);

        // 3) Besar efek
        $eta = $r['eta2'];
        $p = [];
        if ($eta !== null) {
            $p[] = "Eta squared (η²) = {$this->n($eta, 3)}: sekitar {$this->n($eta * 100, 1)}% keragaman {$dep} berkaitan dengan perbedaan {$groupVar} ({$this->etaLabel($eta)}). Sisanya {$this->n((1 - $eta) * 100, 1)}% berasal dari faktor lain/variasi individu.";
            if ($sig && $eta < 0.01) {
                $p[] = 'Signifikan namun efeknya sangat kecil; kemungkinan karena jumlah data besar.';
            } elseif (! $sig && $eta >= 0.06) {
                $p[] = 'Efeknya tidak kecil tetapi tidak signifikan, kemungkinan karena data per kelompok terlalu sedikit.';
            }
        }
        if ($r['omega2'] !== null) {
            $p[] = "Omega squared (ω²) = {$this->n($r['omega2'], 3)} adalah versi η² yang dikoreksi untuk ukuran sampel, sehingga lebih konservatif.";
        }
        $s3 = $this->section('Seberapa besar pengaruh kelompok', $p);

        // 4) Asumsi
        $p = [];
        $lev = $r['levene'];
        $welch = $r['welch'];
        if ($lev === null) {
            $p[] = 'Uji Levene tidak dapat dihitung.';
        } elseif ($lev['p'] < $alpha) {
            $p[] = "Uji Levene signifikan ({$this->pText($lev['p'])}): varians antar kelompok tidak homogen, sehingga asumsi ANOVA biasa kurang terpenuhi.";
            if ($welch !== null) {
                $wSig = $welch['p'] < $alpha;
                $p[] = "Uji Welch yang tidak butuh varians sama memberi {$this->pText($welch['p'])}, ".($wSig === $sig
                    ? 'kesimpulannya sama dengan ANOVA biasa sehingga hasil ini kokoh.'
                    : 'kesimpulannya BERBEDA dari ANOVA biasa, jadi pegang hasil Welch.');
            }
        } else {
            $p[] = "Uji Levene tidak signifikan ({$this->pText($lev['p'])}): varians antar kelompok cukup homogen, asumsi ANOVA terpenuhi.";
        }
        $sizes = array_column($desc, 'n');
        if ($sizes !== [] && min($sizes) > 0 && max($sizes) / min($sizes) >= 3) {
            $p[] = 'Ukuran kelompok sangat timpang (dari '.min($sizes).' sampai '.max($sizes).' data), yang membuat ANOVA lebih rentan terhadap pelanggaran asumsi varians sama.';
        }
        if ($sizes !== [] && min($sizes) < 5) {
            $p[] = 'Ada kelompok yang berisi kurang dari 5 data; rata-ratanya kurang stabil dan perlu ditafsirkan hati-hati.';
        }
        $s4 = $this->section('Pemeriksaan asumsi', $p);

        // 5) Post hoc
        $p = [];
        $post = $r['post'] ?? [];
        if ($post === []) {
            if ($k > 10) {
                $p[] = 'Post hoc tidak ditampilkan karena jumlah kelompok terlalu banyak.';
            }
        } elseif (! $sig) {
            $p[] = 'Karena ANOVA tidak signifikan, tidak ada alasan memeriksa pasangan kelompok satu per satu; tabel Multiple Comparisons hanya sebagai informasi tambahan.';
        } else {
            $sigPairs = array_values(array_filter($post, fn ($x) => $x['p'] < $alpha));
            if ($sigPairs === []) {
                $p[] = 'ANOVA signifikan tetapi tidak ada pasangan yang signifikan setelah koreksi Bonferroni. Koreksi ini ketat (sengaja untuk mencegah temuan palsu dari banyak perbandingan), sehingga perbedaan mungkin tersebar tipis antar kelompok.';
            } else {
                usort($sigPairs, fn ($x, $y) => abs($y['diff']) <=> abs($x['diff']));
                $lines = [];
                foreach (array_slice($sigPairs, 0, 5) as $x) {
                    $lines[] = "{$x['i']} vs {$x['j']}: selisih {$this->n($x['diff'], 2)} ({$this->pText($x['p'])})";
                }
                $p[] = count($sigPairs).' dari '.count($post).' pasangan kelompok berbeda signifikan setelah koreksi Bonferroni. Terbesar: '.implode('; ', $lines).(count($sigPairs) > 5 ? '; …' : '').'.';
                $p[] = 'Pasangan yang tidak tercantum tidak dapat dibedakan secara statistik.';
            }
        }
        $s5 = $this->section('Kelompok mana yang berbeda', $p);

        return $this->clean([$s1, $s2, $s3, $s4, $s5]);
    }

    // ================================================================== Means

    /**
     * Penjelasan untuk satu pasangan "dependen menurut independen" pada menu Means.
     *
     * @param  array{dep: string, ind: string, l2: ?string, total: int, included: int, excluded: int, groups: array<int, array{label: string, n: int, mean: ?float, sd: ?float}>, anova: ?array<string, mixed>, anovaAsked: bool, linAsked: bool, numericInd: bool, stats: array<int, string>}  $m
     * @return array<int, array<string, mixed>>
     */
    public function means(array $m, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $dep = $m['dep'];
        $ind = $m['ind'];
        $groups = array_values(array_filter($m['groups'], fn ($g) => $g['mean'] !== null));
        $k = count($groups);
        $out = [];

        // 1) Gambaran kelompok
        $p = [];
        $p[] = "Tabel Report merangkum {$dep} pada {$k} kategori {$ind}".($m['l2'] !== null ? " yang dirinci lagi menurut {$m['l2']}" : '').". Data yang dipakai {$m['included']} dari {$m['total']} baris"
            .($m['excluded'] > 0 ? "; {$m['excluded']} baris dikeluarkan karena salah satu variabelnya kosong (lihat Case Processing Summary)." : ', tidak ada baris yang dikeluarkan.');
        if ($k >= 2) {
            $byMean = $groups;
            usort($byMean, fn ($a, $b) => $b['mean'] <=> $a['mean']);
            $top = $byMean[0];
            $bottom = $byMean[$k - 1];
            $p[] = "Rata-rata {$dep} tertinggi pada {$ind} = {$top['label']} ({$this->n($top['mean'])}, n = {$top['n']}) dan terendah pada {$bottom['label']} ({$this->n($bottom['mean'])}, n = {$bottom['n']}); selisihnya {$this->n($top['mean'] - $bottom['mean'], 3)}.";

            $withSd = array_values(array_filter($groups, fn ($g) => $g['sd'] !== null));
            if (count($withSd) >= 2) {
                usort($withSd, fn ($a, $b) => $b['sd'] <=> $a['sd']);
                $wide = $withSd[0];
                $narrow = $withSd[count($withSd) - 1];
                $p[] = "Nilai paling beragam ada pada {$ind} = {$wide['label']} (SD = {$this->n($wide['sd'])}) dan paling seragam pada {$narrow['label']} (SD = {$this->n($narrow['sd'])}).";
            }
        }
        $sizes = array_column($groups, 'n');
        if ($sizes !== [] && min($sizes) < 5) {
            $p[] = 'Ada kategori yang berisi kurang dari 5 data; rata-rata kategori itu kurang stabil dan perlu ditafsirkan hati-hati.';
        }
        if ($sizes !== [] && min($sizes) > 0 && max($sizes) / min($sizes) >= 3) {
            $p[] = 'Ukuran kategori sangat timpang (dari '.min($sizes).' sampai '.max($sizes).' data).';
        }
        $out[] = $this->section('Gambaran kategori', $p);

        // 2) ANOVA dan eta
        $a = $m['anova'];
        if ($m['anovaAsked'] && $a === null) {
            $out[] = $this->section('ANOVA tidak dapat dihitung', ['Dibutuhkan minimal 2 kategori yang berisi data dan jumlah data yang lebih banyak daripada jumlah kategori.']);
        }
        if ($a !== null) {
            $c = $a['core'];
            $p0 = $c['p'];
            $sig = $p0 !== null && $p0 < $alpha;

            $p = [];
            if ($c['f'] !== null) {
                $p[] = "Between Groups (Combined) mengukur seberapa jauh rata-rata antar kategori {$ind} menyebar (mean square = {$this->n($c['ms_between'], 3)}), sedangkan Within Groups mengukur keragaman di dalam kategori (mean square = {$this->n($c['ms_within'], 3)}). Rasionya F = {$this->n($c['f'], 3)} (df = {$c['df_between']} dan {$c['df_within']}), {$this->pText($p0)}.";
            }
            if ($p0 === null) {
                $p[] = 'Nilai p tidak dapat dihitung karena data tidak bervariasi.';
            } elseif ($sig) {
                $p[] = "p lebih kecil dari α ({$this->alphaText($conf)}), maka H0 ditolak: paling tidak satu kategori {$ind} memiliki rata-rata {$dep} yang berbeda.";
                if ($p0 > $alpha / 2) {
                    $p[] = 'Nilai p hanya sedikit di bawah α sehingga kesimpulannya belum sangat kuat.';
                }
            } else {
                $p[] = "p tidak lebih kecil dari α ({$this->alphaText($conf)}), maka H0 tidak ditolak: perbedaan rata-rata antar kategori {$ind} masih bisa muncul akibat keragaman biasa di dalam kategori.";
                if ($p0 < 2 * $alpha) {
                    $p[] = 'Nilai p mendekati batas α; bukti yang ada belum cukup, bukan berarti tidak ada perbedaan.';
                }
            }
            $out[] = $this->section($sig ? 'Mengapa hasilnya signifikan' : 'Mengapa hasilnya tidak signifikan', $p);

            $p = [];
            if ($a['eta2'] !== null) {
                $p[] = "Eta = {$this->n($a['eta'], 3)} dan Eta Squared = {$this->n($a['eta2'], 3)}: sekitar {$this->n($a['eta2'] * 100, 1)}% keragaman {$dep} berkaitan dengan perbedaan {$ind} ({$this->etaLabel($a['eta2'])}). Sisanya {$this->n((1 - $a['eta2']) * 100, 1)}% berasal dari faktor lain atau variasi individu.";
                if ($sig && $a['eta2'] < 0.01) {
                    $p[] = 'Signifikan namun efeknya sangat kecil; kemungkinan karena jumlah data besar.';
                } elseif (! $sig && $a['eta2'] >= 0.06) {
                    $p[] = 'Efeknya tidak kecil tetapi tidak signifikan, kemungkinan karena data per kategori terlalu sedikit.';
                }
            }
            $out[] = $this->section('Seberapa besar pengaruh '.$ind, $p);

            // 3) Linearitas
            $l = $a['lin'];
            if ($l !== null) {
                $linSig = $l['p_lin'] !== null && $l['p_lin'] < $alpha;
                $devSig = $l['p_dev'] !== null && $l['p_dev'] < $alpha;
                $dir = $l['r'] === null ? null : ($l['r'] >= 0 ? 'naik' : 'turun');
                $p = [];
                if ($l['r'] !== null) {
                    $p[] = "R = {$this->n($l['r'], 3)} dan R Squared = {$this->n($l['r2'], 3)}: bila hubungan {$ind} dengan {$dep} digambarkan sebagai garis lurus, garis itu menjelaskan sekitar {$this->n($l['r2'] * 100, 1)}% keragaman {$dep} (arah garis {$dir} {$this->strength($l['r'])}).";
                }
                if ($l['p_dev'] === null) {
                    $p[] = "Hanya ada dua kategori {$ind}, sehingga selalu bisa dihubungkan dengan garis lurus dan baris Deviation from Linearity tidak punya derajat bebas.";
                    $p[] = "Komponen linear {$this->pText($l['p_lin'])}, ".($linSig ? 'signifikan.' : 'tidak signifikan.');
                } elseif ($linSig && ! $devSig) {
                    $p[] = "Komponen linear signifikan ({$this->pText($l['p_lin'])}) sedangkan penyimpangan dari garis lurus tidak ({$this->pText($l['p_dev'])}): rata-rata {$dep} berubah secara kira-kira lurus mengikuti {$ind}.";
                } elseif ($linSig && $devSig) {
                    $p[] = "Ada kecenderungan linear ({$this->pText($l['p_lin'])}), tetapi penyimpangan dari garis lurus juga signifikan ({$this->pText($l['p_dev'])}): polanya tidak sepenuhnya lurus, mungkin melengkung atau naik-turun.";
                } elseif (! $linSig && $devSig) {
                    $p[] = "Komponen linear tidak signifikan ({$this->pText($l['p_lin'])}) namun penyimpangan dari garis lurus signifikan ({$this->pText($l['p_dev'])}): perbedaan antar kategori ada, tetapi bukan pola lurus (misalnya berbentuk lengkung).";
                } else {
                    $p[] = "Komponen linear ({$this->pText($l['p_lin'])}) maupun penyimpangannya ({$this->pText($l['p_dev'])}) tidak signifikan: tidak ada pola yang jelas antara {$ind} dan {$dep}.";
                }
                if ($a['eta2'] !== null && $l['r2'] !== null && $a['eta2'] - $l['r2'] >= 0.05) {
                    $p[] = "Eta Squared ({$this->n($a['eta2'], 3)}) jauh di atas R Squared ({$this->n($l['r2'], 3)}); selisihnya menandakan sebagian perbedaan antar kategori tidak mengikuti garis lurus.";
                }
                $out[] = $this->section('Apakah hubungannya linear?', $p);
            } elseif ($m['linAsked'] && ! $m['numericInd']) {
                $out[] = $this->section('Uji linearitas tidak dihitung', ["{$ind} bukan variabel numerik, sehingga uji linearitas tidak bisa dilakukan."]);
            }

            if ($m['l2'] !== null) {
                $out[] = $this->section('Catatan lapisan kedua', ["ANOVA, Eta, dan uji linearitas dihitung hanya untuk lapisan pertama ({$ind}); {$m['l2']} sebagai lapisan kedua hanya merinci tabel Report, seperti di SPSS."]);
            }
        }

        // 4) Cara membaca tabel Report (hanya statistik yang dipilih)
        $items = [];
        $meaning = [
            'mean' => 'Mean: rata-rata nilai di kategori itu.',
            'n' => 'N: banyaknya data yang dipakai di kategori itu.',
            'sd' => 'Std. Deviation: seberapa menyebar nilai di sekitar rata-rata (pembagi n − 1).',
            'median' => 'Median: nilai tengah setelah data diurutkan, tidak terpengaruh nilai ekstrem.',
            'gmedian' => 'Grouped Median: median bila tiap nilai dianggap titik tengah kelas.',
            'se' => 'Std. Error of Mean: ketelitian rata-rata sampel, SD dibagi akar n.',
            'sum' => 'Sum: jumlah seluruh nilai.',
            'min' => 'Minimum: nilai terkecil.',
            'max' => 'Maximum: nilai terbesar.',
            'range' => 'Range: Maximum dikurangi Minimum.',
            'first' => 'First: nilai pertama di kategori itu menurut urutan data.',
            'last' => 'Last: nilai terakhir di kategori itu menurut urutan data.',
            'var' => 'Variance: kuadrat dari Std. Deviation.',
            'kurt' => 'Kurtosis: keruncingan sebaran; mendekati 0 berarti seperti sebaran normal.',
            'sekurt' => 'Std. Error of Kurtosis: kekeliruan baku kurtosis.',
            'skew' => 'Skewness: kemiringan sebaran; 0 simetris, positif condong ke nilai besar, negatif ke nilai kecil.',
            'seskew' => 'Std. Error of Skewness: kekeliruan baku skewness.',
            'psum' => '% of Total Sum: sumbangan kategori terhadap jumlah seluruh nilai.',
            'pn' => '% of Total N: porsi kategori terhadap seluruh data.',
            'psumin' => '% of Sum in: sumbangan terhadap jumlah nilai pada lapisan di atasnya.',
            'pnin' => '% of N in: porsi data terhadap lapisan di atasnya.',
            'gmean' => 'Geometric Mean: akar ke-n dari hasil kali nilai, hanya untuk nilai positif.',
            'hmean' => 'Harmonic Mean: n dibagi jumlah kebalikan nilai.',
        ];
        foreach ($m['stats'] as $key) {
            if (isset($meaning[$key])) {
                $items[] = $meaning[$key];
            }
        }
        $out[] = $this->section('Cara membaca tabel Report', ['Tanda "-" berarti statistiknya tidak dapat dihitung (misalnya SD untuk satu data).'], $items);

        return $this->clean($out);
    }

    // ================================================================== Correlate

    /**
     * @param  array<int, array{a: string, b: string, n: int, r: ?float, p: ?float}>  $pairs
     * @return array<int, array<string, mixed>>
     */
    public function bivariate(array $pairs, string $method, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $valid = array_values(array_filter($pairs, fn ($x) => $x['r'] !== null));
        if ($valid === []) {
            return $this->clean([$this->section('Mengapa tidak ada hasil', [
                'Korelasi tidak dapat dihitung karena tiap pasangan punya kurang dari 3 data lengkap atau salah satu variabelnya konstan (nilainya sama semua).',
            ])]);
        }

        $sigPairs = array_values(array_filter($valid, fn ($x) => $x['p'] !== null && $x['p'] < $alpha));
        $methodName = ['pearson' => 'Pearson', 'spearman' => 'Spearman', 'kendall' => 'Kendall tau-b'][$method] ?? 'Pearson';

        // 1) Cara membaca
        $p = ["{$methodName} menghasilkan koefisien antara −1 dan +1. Tanda + berarti kedua variabel cenderung naik bersama, tanda − berarti satu naik saat yang lain turun, dan mendekati 0 berarti tidak ada hubungan "
            .($method === 'pearson' ? 'linear.' : 'searah-peringkat (monoton).')];
        $s1 = $this->section('Cara membaca koefisien', $p);

        // 2) Pasangan menonjol
        usort($valid, fn ($x, $y) => abs($y['r']) <=> abs($x['r']));
        $top = $valid[0];
        $topSig = $top['p'] !== null && $top['p'] < $alpha;
        $p = [];
        $p[] = "Hubungan terkuat ada pada {$top['a']} dan {$top['b']}: koefisien {$this->n($top['r'], 3)} ({$this->strength($top['r'])}, ".($top['r'] >= 0 ? 'searah' : 'berlawanan arah')."), n = {$top['n']}, {$this->pText($top['p'])}.";
        $p[] = $top['r'] >= 0
            ? "Artinya, subjek dengan {$top['a']} yang lebih tinggi cenderung memiliki {$top['b']} yang lebih tinggi pula."
            : "Artinya, subjek dengan {$top['a']} yang lebih tinggi cenderung memiliki {$top['b']} yang lebih rendah.";
        if ($method === 'pearson') {
            $p[] = 'Kuadratnya (r² = '.$this->n($top['r'] ** 2, 3).') berarti sekitar '.$this->n($top['r'] ** 2 * 100, 0)."% variasi salah satu variabel bersama-sama dengan variasi variabel lainnya.";
        }
        if ($topSig && abs($top['r']) < 0.2) {
            $p[] = "Signifikan, tetapi koefisiennya sangat lemah. Ini terjadi karena data banyak (n = {$top['n']}) sehingga hubungan sekecil apa pun terdeteksi; secara praktis hubungannya nyaris tak berarti.";
        } elseif (! $topSig && abs($top['r']) >= 0.3) {
            $p[] = "Koefisiennya tidak kecil, tetapi tidak signifikan karena hanya ada {$top['n']} pasangan data; dengan data sedikit, koefisien sebesar itu masih bisa muncul secara kebetulan.";
        }
        $s2 = $this->section('Pasangan variabel paling menonjol', $p);

        // 3) Ringkasan signifikansi
        $p = [];
        $items = [];
        $pairCount = count($pairs);
        if ($sigPairs === []) {
            $p[] = 'Tidak ada pasangan yang signifikan pada α = '.$this->alphaText($conf).'. Artinya, pada data ini tidak ada bukti cukup bahwa variabel-variabel tersebut saling berhubungan.';
        } else {
            $p[] = count($sigPairs)." dari {$pairCount} pasangan signifikan pada α = ".$this->alphaText($conf).'.';
            foreach (array_slice($sigPairs, 0, 6) as $x) {
                $items[] = "{$x['a']} – {$x['b']}: ".$this->n($x['r'], 3).' ('.$this->strength($x['r']).', '.($x['r'] >= 0 ? 'positif' : 'negatif').')';
            }
        }
        $weakSig = array_filter($sigPairs, fn ($x) => abs($x['r']) < 0.2);
        if ($weakSig !== []) {
            $p[] = count($weakSig).' pasangan signifikan hanya karena datanya banyak padahal koefisiennya sangat lemah.';
        }
        if ($pairCount >= 4) {
            $expected = $pairCount * $alpha;
            $p[] = "Karena {$pairCount} pasangan diuji sekaligus, secara kebetulan sekitar ".$this->n($expected, 1).' pasangan bisa tampak signifikan walau sebenarnya tidak berhubungan. Utamakan pasangan yang koefisiennya kuat dan masuk akal secara teori.';
        }
        $s3 = $this->section('Pasangan yang signifikan', $p, $items);

        // 4) Catatan
        $ns = array_column($valid, 'n');
        $p = [];
        if ($ns !== [] && min($ns) !== max($ns)) {
            $p[] = 'Jumlah data tiap pasangan berbeda ('.min($ns).' sampai '.max($ns).') karena sel kosong, sehingga kekuatan uji antar pasangan tidak sama.';
        }
        if ($ns !== [] && min($ns) < 20) {
            $p[] = 'Ada pasangan dengan kurang dari 20 data; koefisien dari sampel sekecil itu mudah berubah drastis oleh satu-dua data.';
        }
        $p[] = $method === 'pearson'
            ? 'Pearson mudah terpengaruh pencilan. Bila di scatter plot ada titik yang jauh dari kumpulan lainnya, coba Spearman sebagai pembanding.'
            : 'Karena berbasis peringkat, hasil ini tidak terpengaruh nilai ekstrem, tetapi tidak menunjukkan seberapa besar kenaikan, hanya konsistensi arah.';
        $p[] = 'Korelasi tidak membuktikan sebab-akibat: dua variabel bisa berhubungan karena dipengaruhi variabel ketiga (lihat menu Partial untuk mengujinya).';
        $s4 = $this->section('Hal yang perlu diperhatikan', $p);

        return $this->clean([$s1, $s2, $s3, $s4]);
    }

    /**
     * @param  array<int, string>  $controls
     * @param  array<string, mixed>  $r  hasil CorrelateCalculator::partial
     * @return array<int, array<string, mixed>>
     */
    public function partial(string $x, string $y, array $controls, float $zero, float $zeroP, array $r, int $n, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $partial = (float) $r['r'];
        $sig = $r['p'] < $alpha;
        $zeroSig = $zeroP < $alpha;
        $ctrl = implode(', ', $controls);
        $plural = count($controls) > 1 ? 'variabel-variabel kontrol itu' : 'variabel kontrol itu';

        // 1) Maksud
        $p = ["Korelasi parsial mengukur hubungan {$x} dan {$y} setelah pengaruh {$ctrl} dibuang secara statistik. Pertanyaannya: apakah hubungan keduanya masih ada bila {$plural} dianggap sama untuk semua orang?"];
        $s1 = $this->section('Apa yang diuji', $p);

        // 2) Perubahan
        $p = ["Tanpa kontrol, korelasi {$x} dan {$y} = {$this->n($zero, 3)} ({$this->strength($zero)}, {$this->pText($zeroP)}). Dengan kontrol, korelasinya menjadi {$this->n($partial, 3)} ({$this->strength($partial)}, {$this->pText($r['p'])})."];
        $drop = abs($zero) > 1e-9 ? (abs($zero) - abs($partial)) / abs($zero) * 100 : 0.0;
        if (($zero >= 0) !== ($partial >= 0) && abs($partial) >= 0.1) {
            $p[] = "Arah hubungannya berbalik tanda setelah kontrol. Ini pola khas variabel penekan (suppressor): {$ctrl} sebelumnya menutupi hubungan yang sebenarnya.";
        } elseif ($drop >= 50) {
            $p[] = 'Korelasi turun sekitar '.$this->n($drop, 0)."%. Sebagian besar hubungan awal ternyata 'dipinjam' dari {$ctrl}: kedua variabel tampak berkaitan karena sama-sama berkaitan dengan {$ctrl}.";
        } elseif ($drop >= 15) {
            $p[] = 'Korelasi turun sekitar '.$this->n($drop, 0)."%. Sebagian hubungan memang dijelaskan oleh {$ctrl}, namun masih ada hubungan sisa antara {$x} dan {$y}.";
        } elseif ($drop <= -15) {
            $p[] = 'Korelasi justru menguat sekitar '.$this->n(abs($drop), 0)."% setelah kontrol, artinya {$ctrl} sebelumnya sedikit menutupi hubungan sebenarnya.";
        } else {
            $p[] = "Korelasinya nyaris tidak berubah, jadi hubungan {$x} dan {$y} tidak banyak dijelaskan oleh {$ctrl}.";
        }
        $s2 = $this->section('Apa yang berubah setelah kontrol', $p);

        // 3) Mengapa begitu
        $p = [];
        if ($sig && $zeroSig) {
            $p[] = "Hubungan signifikan sebelum maupun sesudah kontrol (p = {$this->n($r['p'], 3)} < α): {$x} dan {$y} tetap berhubungan bahkan setelah {$ctrl} disingkirkan, sehingga hubungan itu tidak sekadar 'pinjaman' dari variabel kontrol.";
        } elseif (! $sig && $zeroSig) {
            $p[] = "Sebelum kontrol hubungan signifikan, tetapi setelah kontrol tidak lagi ({$this->pText($r['p'])} ≥ α). Ini mengindikasikan hubungan awal kemungkinan besar semu atau dijelaskan sepenuhnya oleh {$ctrl}.";
        } elseif ($sig && ! $zeroSig) {
            $p[] = "Sebelum kontrol hubungan tidak signifikan, tetapi setelah {$ctrl} dikendalikan hubungannya muncul signifikan ({$this->pText($r['p'])}). Hubungan sebenarnya tertutup oleh pengaruh {$ctrl}.";
        } else {
            $p[] = "Hubungan tidak signifikan baik sebelum maupun sesudah kontrol: tidak ada bukti cukup bahwa {$x} dan {$y} berhubungan pada data ini.";
        }
        $tText = isset($r['t']) && is_finite((float) $r['t']) ? $this->n((float) $r['t'], 3) : '-';
        $p[] = "Uji dilakukan dengan t = {$tText} dan df = {$r['df']} (N − 2 − jumlah kontrol), memakai {$n} baris yang lengkap.";
        $s3 = $this->section('Mengapa hasilnya begitu', $p);

        // 4) Catatan
        $p = [];
        if ($n < 30) {
            $p[] = "Hanya {$n} baris lengkap yang dipakai; korelasi parsial lebih mudah berubah-ubah pada sampel sekecil ini.";
        }
        if ($r['df'] < 10) {
            $p[] = "Derajat bebas hanya {$r['df']}, sehingga uji ini kurang bertenaga.";
        }
        $p[] = 'Korelasi parsial hanya menyingkirkan pengaruh variabel kontrol yang Anda pilih. Variabel lain yang tidak masuk analisis tetap bisa memengaruhi hubungan, dan hasilnya tetap bukan bukti sebab-akibat.';
        $s4 = $this->section('Hal yang perlu diperhatikan', $p);

        return $this->clean([$s1, $s2, $s3, $s4]);
    }

    /**
     * @param  array<int, string>  $varNames
     * @param  array<string, mixed>  $best  ['a' => label, 'b' => label, 'v' => nilai, 'va' => vektor, 'vb' => vektor]
     * @param  array<string, mixed>  $worst
     * @param  array<int, float>  $ranges  rentang tiap variabel pada kasus lengkap
     * @return array<int, array<string, mixed>>
     */
    public function distance(string $measure, bool $similarity, bool $standardized, array $varNames, int $valid, int $shown, int $totalRows, ?array $best, ?array $worst, ?float $average, array $ranges): array
    {
        $out = [];

        // 1) Cara membaca
        $p = [$similarity
            ? 'Ukuran ini menilai KEMIRIPAN pola antar kasus: +1 berarti pola nilai identik, 0 tidak ada kemiripan, −1 berlawanan.'
            : 'Ukuran ini menilai JARAK antar kasus: makin kecil makin mirip, 0 berarti kedua kasus identik pada semua variabel yang dipakai.'];
        $p[] = 'Tiap kasus (baris) digambarkan oleh nilainya pada '.count($varNames).' variabel ('.implode(', ', $varNames)."); jarak dihitung antar kasus, bukan antar variabel. Matriks menampilkan {$shown} dari {$valid} kasus lengkap.";
        $out[] = $this->section('Cara membaca matriks', $p);

        if ($best === null || $worst === null) {
            return $this->clean($out);
        }

        // 2) Pasangan paling mirip
        $p = [];
        $p[] = "Pasangan paling ".($similarity ? 'mirip' : 'dekat')." adalah {$best['a']} dan {$best['b']} ({$this->n($best['v'], 3)}).";
        $diffs = $this->vectorDiffs($varNames, $best['va'], $best['vb']);
        if ($diffs !== []) {
            $p[] = 'Alasannya terlihat dari nilai mereka: '.$this->vectorText($varNames, $best['a'], $best['va'], $best['b'], $best['vb'], $standardized).'.';
        }
        $out[] = $this->section('Kasus yang paling mirip', $p);

        // 3) Pasangan paling berbeda
        $p = [];
        $p[] = "Pasangan paling ".($similarity ? 'berbeda' : 'jauh')." adalah {$worst['a']} dan {$worst['b']} ({$this->n($worst['v'], 3)}).";
        $worstDiffs = $this->vectorDiffs($varNames, $worst['va'], $worst['vb']);
        if ($worstDiffs !== []) {
            arsort($worstDiffs);
            $key = (string) array_key_first($worstDiffs);
            $idx = (int) array_search($key, $varNames, true);
            $valA = $this->n((float) $worst['va'][$idx], 2);
            $valB = $this->n((float) $worst['vb'][$idx], 2);
            $p[] = "Perbedaan terbesar ada pada variabel {$key}: {$worst['a']} = {$valA} sedangkan {$worst['b']} = {$valB}"
                .($standardized ? ' (nilai z-score).' : '.');
        }
        if ($average !== null) {
            $p[] = 'Rata-rata seluruh pasangan = '.$this->n($average, 3).'; pasangan paling '.($similarity ? 'mirip' : 'dekat').' dan paling '.($similarity ? 'berbeda' : 'jauh').' memberi gambaran rentang keragaman antar kasus.';
        }
        $out[] = $this->section('Kasus yang paling berbeda', $p);

        // 4) Catatan
        $p = [];
        $rangeOk = array_filter($ranges, fn ($v) => $v > 0);
        if (! $standardized && count($rangeOk) >= 2 && max($rangeOk) / min($rangeOk) >= 10 && ! $similarity) {
            $maxIdx = (int) array_search(max($rangeOk), $ranges, true);
            $p[] = "Data belum distandarkan dan rentang variabel sangat berbeda: {$varNames[$maxIdx]} berskala hingga ".$this->n(max($rangeOk) / min($rangeOk), 0).' kali variabel lain, sehingga hampir seluruh nilai jarak ditentukan olehnya. Centang "Standarkan (z-score)" bila ingin semua variabel berbobot sama.';
        } elseif ($standardized) {
            $p[] = 'Karena data distandarkan, semua variabel berkontribusi setara pada jarak, apa pun satuannya.';
        }
        if ($valid < $totalRows) {
            $p[] = number_format($totalRows - $valid).' dari '.number_format($totalRows).' baris tidak dipakai karena ada sel kosong pada variabel yang dipilih.';
        }
        if ($shown < $valid) {
            $p[] = 'Hanya '.$shown.' kasus pertama yang ditampilkan; kasus lain tidak masuk matriks sehingga pasangan terdekat/terjauh di atas hanya berlaku di antara kasus yang tampil.';
        }
        if ($p !== []) {
            $out[] = $this->section('Hal yang perlu diperhatikan', $p);
        }

        return $this->clean($out);
    }

    // ================================================================== Loglinear

    /**
     * @param  array<int, string>  $significantParams
     * @return array<int, array<string, mixed>>
     */
    public function loglinearGeneral(string $modelText, bool $saturated, array $names, float $g2, float $x2, int $df, ?float $fitP, int $params, int $cells, int $valid, int $zeroCells, array $significantParams, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $out = [];

        $p = ['Loglinear menganalisis tabel frekuensi silang antar variabel kategorik ('.implode(', ', $names)."). Model yang dicoba: {$modelText}. Efek utama memperhitungkan perbedaan jumlah antar kategori, sedangkan interaksi menandakan variabel-variabel itu saling berhubungan."];
        $out[] = $this->section('Apa yang dilakukan model ini', $p);

        $p = [];
        if ($saturated || $fitP === null) {
            $p[] = 'Model jenuh memuat semua interaksi sehingga mencocokkan setiap sel dengan sempurna (G² = 0, df = 0). Karena itu tidak ada uji kecocokan; yang diperiksa adalah parameter (efek) di dalamnya.';
            if ($significantParams === []) {
                $p[] = 'Tidak ada parameter yang signifikan secara individual: pada data ini tidak ada bukti kuat adanya efek tertentu yang menonjol.';
            } else {
                $p[] = count($significantParams).' parameter signifikan (uji Wald), antara lain '.implode('; ', array_slice($significantParams, 0, 3)).'. Parameter bertanda interaksi (dengan tanda *) menunjukkan variabel-variabel itu berhubungan pada kategori tersebut.';
            }
        } else {
            $good = $fitP >= $alpha;
            $p[] = 'Uji kecocokan membandingkan frekuensi yang teramati dengan frekuensi yang diprediksi model: G² = '.$this->n($g2, 2).', Pearson χ² = '.$this->n($x2, 2).", df = {$df}, {$this->pText($fitP)}.";
            $p[] = $good
                ? 'Karena Sig. tidak lebih kecil dari α ('.$this->alphaText($conf).'), model cocok dengan data: selisih antara data dan prediksi model masih wajar sebagai variasi acak, jadi tidak ada efek penting yang terlewat.'
                : 'Karena Sig. lebih kecil dari α ('.$this->alphaText($conf).'), model TIDAK cocok: ada pola pada data (misalnya hubungan antar variabel) yang belum ditangkap model. Coba model dengan interaksi lebih tinggi atau gunakan Model Selection.';
            if (str_contains($modelText, '*') === false && count($names) >= 2) {
                $p[] = $good
                    ? 'Model ini hanya berisi efek utama (independensi): cocoknya model berarti variabel-variabel tersebut tampak saling tidak berhubungan.'
                    : 'Model ini mengasumsikan variabel-variabel saling bebas; gagalnya model menunjukkan ada hubungan antar variabel.';
            }
        }
        $out[] = $this->section('Mengapa hasilnya begitu', $p);

        $p = [];
        $avg = $cells > 0 ? $valid / $cells : 0.0;
        $p[] = "Tabel memiliki {$cells} sel untuk {$valid} kasus, rata-rata ".$this->n($avg, 1).' kasus per sel.';
        if ($avg < 5) {
            $p[] = 'Rata-rata di bawah 5 per sel, jadi pendekatan chi-square kurang akurat dan hasil perlu ditafsirkan hati-hati; pertimbangkan menggabung kategori.';
        }
        if ($zeroCells > 0) {
            $p[] = "{$zeroCells} sel berfrekuensi 0, yang bisa membuat estimasi parameter tidak stabil.";
        }
        $out[] = $this->section('Hal yang perlu diperhatikan', $p);

        return $this->clean($out);
    }

    /**
     * @param  array<int, array{effect: string, dg2: float, p: ?float}>  $effects
     * @return array<int, array<string, mixed>>
     */
    public function loglinearLogit(string $dep, array $inds, string $modelLabel, float $g2, int $df, ?float $fitP, array $effects, string $modelKey, int $valid, int $cells, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $out = [];

        $p = ["Logit loglinear melihat apakah kategori {$dep} (misalnya jawaban ya/tidak) berbeda menurut kombinasi ".implode(', ', $inds).". Model yang dicoba: {$modelLabel}."];
        $out[] = $this->section('Apa yang dilakukan model ini', $p);

        $p = [];
        if ($fitP === null) {
            $p[] = 'Model jenuh mencocokkan semua sel dengan sempurna, jadi tidak ada uji kecocokan.';
        } elseif ($fitP >= $alpha) {
            $p[] = 'Kecocokan model: G² = '.$this->n($g2, 2).", df = {$df}, {$this->pText($fitP)} (≥ α). Model cocok dengan data, jadi pola {$dep} dapat dijelaskan cukup baik oleh efek yang ada di model.";
        } else {
            $p[] = 'Kecocokan model: G² = '.$this->n($g2, 2).", df = {$df}, {$this->pText($fitP)} (< α). Model tidak cocok, artinya ada efek penting terhadap {$dep} yang belum dimasukkan.";
        }

        if ($effects !== []) {
            $sigEffects = array_values(array_filter($effects, fn ($e) => $e['p'] !== null && $e['p'] < $alpha));
            if ($sigEffects === []) {
                $p[] = "Pada uji tiap efek, tidak ada faktor yang berpengaruh signifikan terhadap {$dep}: peluang kategori {$dep} tidak berbeda nyata di antara kelompok-kelompok faktor tersebut.";
            } else {
                $lines = array_map(fn ($e) => $e['effect'].' (ΔG² = '.$this->n($e['dg2'], 2).', '.$this->pText($e['p']).')', $sigEffects);
                $p[] = "Faktor yang berpengaruh signifikan terhadap {$dep}: ".implode('; ', $lines).'. Untuk tiap efek, uji membandingkan model dengan vs tanpa efek itu; makin besar ΔG², makin penting efeknya.';
            }
            $nonSig = array_values(array_filter($effects, fn ($e) => $e['p'] === null || $e['p'] >= $alpha));
            if ($nonSig !== [] && $sigEffects !== []) {
                $p[] = 'Efek yang tidak signifikan: '.implode(', ', array_map(fn ($e) => $e['effect'], $nonSig)).'.';
            }
        } elseif ($modelKey === 'independence') {
            $p[] = "Model ini mengasumsikan {$dep} tidak dipengaruhi faktor independen. Bila model ini cocok, faktor-faktor itu memang tidak berpengaruh; bila tidak cocok, gunakan model Efek utama.";
        }
        $out[] = $this->section('Mengapa hasilnya begitu', $p);

        $p = [];
        $avg = $cells > 0 ? $valid / $cells : 0.0;
        $p[] = 'Parameter Exp(B) pada tabel adalah rasio odds: nilai di atas 1 berarti odds kategori tersebut lebih besar daripada kategori acuan, di bawah 1 berarti lebih kecil, dan sama dengan 1 berarti tidak ada beda.';
        if ($avg < 5) {
            $p[] = 'Rata-rata '.$this->n($avg, 1).' kasus per sel (kurang dari 5) membuat estimasi kurang stabil; pertimbangkan menggabung kategori.';
        }
        $out[] = $this->section('Cara membaca & catatan', $p);

        return $this->clean($out);
    }

    /**
     * @param  array<int, string>  $removed
     * @param  array<int, array{k: int, p: ?float}>  $kway
     * @return array<int, array<string, mixed>>
     */
    public function loglinearSelection(array $names, array $removed, string $finalText, ?float $finalP, float $finalG2, int $finalDf, array $kway, int $steps, bool $hitLimit, int $valid, int $cells, int $conf): array
    {
        $alpha = 1 - $conf / 100;
        $out = [];

        $p = ['Model Selection mencari model paling sederhana yang masih cocok dengan data. Mulai dari model jenuh (semua interaksi), lalu di tiap langkah efek yang paling tidak signifikan dihapus selama nilai p-nya ≥ α ('.$this->alphaText($conf).'). Proses berhenti ketika semua efek yang tersisa signifikan.'];
        $out[] = $this->section('Apa yang dilakukan analisis ini', $p);

        $p = [];
        if ($removed === []) {
            $p[] = 'Tidak ada efek yang bisa dihapus karena setiap efek, termasuk interaksi tertinggi, signifikan. Artinya hubungan antar variabel ('.implode(', ', $names).') memang rumit dan model jenuh dipertahankan sebagai penjelasan terbaik.';
        } else {
            $p[] = count($removed).' efek dihapus karena tidak signifikan: '.implode(', ', $removed).". Efek-efek itu tidak menambah daya jelas terhadap data, sehingga model akhir lebih sederhana: {$finalText}.";
            if ($finalP !== null) {
                $p[] = 'Model akhir '.($finalP >= $alpha ? 'cocok' : 'masih kurang cocok').' dengan data (G² = '.$this->n($finalG2, 2).", df = {$finalDf}, {$this->pText($finalP)}). "
                    .($finalP >= $alpha
                        ? 'Selisih data dan prediksi model wajar sebagai variasi acak, jadi penyederhanaan itu tidak mengorbankan ketepatan.'
                        : 'Meski begitu ada pola yang belum tertangkap; periksa tabel residual atau pertimbangkan menambah efek.');
            }
        }
        if ($steps > 0 && $removed !== []) {
            $p[] = "Eliminasi berlangsung {$steps} langkah; lihat tabel \"Uji penghapusan efek per langkah\" untuk alasan tiap keputusan.";
        }
        if ($hitLimit) {
            $p[] = 'Proses berhenti di batas langkah maksimum, jadi mungkin masih ada efek yang dapat dihapus.';
        }
        $out[] = $this->section('Mengapa model akhirnya seperti ini', $p);

        // Orde interaksi
        $sigK = array_values(array_filter($kway, fn ($x) => $x['p'] !== null && $x['p'] < $alpha));
        $p = [];
        if ($sigK === []) {
            $p[] = 'Pada tabel K-Way, tidak ada tingkat interaksi yang signifikan: variabel-variabel tampak saling bebas dan cukup dijelaskan oleh efek utama.';
        } else {
            $maxK = max(array_column($sigK, 'k'));
            $label = match (true) {
                $maxK >= 3 => "interaksi {$maxK}-arah (hubungan antar {$maxK} variabel sekaligus)",
                $maxK === 2 => 'interaksi 2-arah (hubungan antar pasangan variabel)',
                default => 'efek utama saja',
            };
            $p[] = "Tingkat interaksi tertinggi yang signifikan adalah K = {$maxK}, yakni {$label}. Efek di atas tingkat ini tidak diperlukan untuk menjelaskan data.";
        }
        $out[] = $this->section('Tingkat interaksi yang diperlukan', $p);

        $p = [];
        $avg = $cells > 0 ? $valid / $cells : 0.0;
        $p[] = "Analisis memakai {$valid} kasus lengkap pada {$cells} sel (rata-rata ".$this->n($avg, 1).' kasus per sel).';
        if ($avg < 5) {
            $p[] = 'Rata-rata di bawah 5 per sel membuat uji chi-square kurang akurat; hasil eliminasi bisa berubah bila kategori digabung.';
        }
        $out[] = $this->section('Hal yang perlu diperhatikan', $p);

        return $this->clean($out);
    }

    // ================================================================== Bantu

    private function sampleSizeComment(int $n, ?string $name = null): string
    {
        $subject = $name !== null ? "Data {$name}" : 'Data';
        $text = number_format($n);

        return match (true) {
            $n < 30 => "{$subject} hanya {$text} nilai. Ini sampel kecil: statistik gampang berubah bila satu-dua nilai berganti, dan banyak uji statistik mensyaratkan data berdistribusi normal.",
            $n < 100 => "{$subject} berjumlah {$text}, cukup untuk analisis dasar, namun belum besar bila Anda membandingkan banyak kelompok sekaligus.",
            default => "{$subject} berjumlah {$text}, jumlah yang memadai sehingga estimasi relatif stabil dan uji statistik cukup peka.",
        };
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     * @return array<string, float>
     */
    private function vectorDiffs(array $names, array $a, array $b): array
    {
        $out = [];
        foreach ($names as $i => $name) {
            if (isset($a[$i], $b[$i])) {
                $out[$name] = abs($a[$i] - $b[$i]);
            }
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<int, float>  $va
     * @param  array<int, float>  $vb
     */
    private function vectorText(array $names, string $la, array $va, string $lb, array $vb, bool $standardized): string
    {
        $bits = [];
        foreach (array_slice($names, 0, 4) as $i => $name) {
            if (isset($va[$i], $vb[$i])) {
                $bits[] = "{$name} ".$this->n($va[$i], 2).' vs '.$this->n($vb[$i], 2);
            }
        }

        return implode(', ', $bits).' ('.$la.' vs '.$lb.')'.($standardized ? ', dalam z-score' : '').(count($names) > 4 ? ', dst.' : '');
    }

    private function cohenLabel(float $d): string
    {
        return match (true) {
            $d < 0.2 => 'efek sangat kecil',
            $d < 0.5 => 'efek kecil',
            $d < 0.8 => 'efek sedang',
            default => 'efek besar',
        };
    }

    private function etaLabel(float $eta): string
    {
        return match (true) {
            $eta < 0.01 => 'efek sangat kecil',
            $eta < 0.06 => 'efek kecil',
            $eta < 0.14 => 'efek sedang',
            default => 'efek besar',
        };
    }

    private function strength(float $r): string
    {
        $a = abs($r);

        return match (true) {
            $a < 0.2 => 'sangat lemah',
            $a < 0.4 => 'lemah',
            $a < 0.6 => 'sedang',
            $a < 0.8 => 'kuat',
            default => 'sangat kuat',
        };
    }

    private function pText(?float $p): string
    {
        if ($p === null) {
            return 'p tidak tersedia';
        }

        return $p < 0.001 ? 'p < 0.001' : 'p = '.number_format($p, 3, '.', '');
    }

    private function alphaText(int $conf): string
    {
        return rtrim(rtrim(number_format(1 - $conf / 100, 2, '.', ''), '0'), '.');
    }

    private function n(?float $v, int $d = 2): string
    {
        return StatisticsCalculator::format($v, $d);
    }

    /**
     * @param  array<int, string>  $paragraphs
     * @param  array<int, string>  $items
     * @return array{title: string, paragraphs: array<int, string>, items: array<int, string>}
     */
    private function section(string $title, array $paragraphs, array $items = []): array
    {
        return [
            'title' => $title,
            'paragraphs' => array_values(array_filter($paragraphs, fn ($p) => is_string($p) && $p !== '')),
            'items' => array_values($items),
        ];
    }

    /**
     * Membuang bagian kosong.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<int, array<string, mixed>>
     */
    private function clean(array $sections): array
    {
        return array_values(array_filter($sections, fn ($s) => $s['paragraphs'] !== [] || $s['items'] !== []));
    }
}
