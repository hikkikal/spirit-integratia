-- Migrasi 17: sumber honor. Bawaan 'academia' = honor mingguan disalin dari rekap penghasilan Academia (Integrasia tidak menghitung sendiri).
-- Ganti ke 'integrasia' untuk menyalakan kembali perhitungan lama (cadangan). Aman dijalankan ulang.
INSERT INTO pengaturan (kunci, nilai, catatan) VALUES
  ('sumber_honor', 'academia', 'Sumber honor mingguan: academia (rekap penghasilan Academia) atau integrasia (perhitungan lama).')
ON CONFLICT (kunci) DO NOTHING;
