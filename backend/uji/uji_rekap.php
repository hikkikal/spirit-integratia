<?php
namespace App\Support { final class HonorMinggu { const HAPUS='DELETE'; const TAMBAH_MINGGU='TM'; const TAMBAH_KELAS='TK'; } final class HitungHonor { const SIMPAN='SIMPAN'; } }
namespace {
require __DIR__.'/../app/Support/RekapAcademia.php';
use App\Support\RekapAcademia as R;
$mk=fn($no,$kat,$mulai,$sel)=>['NIP'=>'198504302025212028','Nama'=>'DEWI KURNIAWATI','tgl_mulai'=>$mulai,'tgl_selesai'=>$sel,'nm_kat_kalender'=>"Minggu $no $kat",'wajib_mengajar'=>6,'sks_keseluruhan'=>17,'bruto_total'=>1110000,'pajak_bruto_total'=>55500,'netto_total'=>1054500,
 'bruto_sorted_list'=>[['sks'=>'5.00','tier'=>'100%','jenis'=>'K-1','tarif'=>150000,'subtotal'=>750000],['sks'=>'1.00','tier'=>'100%','jenis'=>'R','tarif'=>120000,'subtotal'=>120000],['sks'=>'4.00','tier'=>'50%','jenis'=>'R','tarif'=>120000,'subtotal'=>240000]],
 'tarifall_sorted_list'=>[['sks'=>5,'jenis'=>'K-1','tarif'=>150000],['sks'=>12,'jenis'=>'R','tarif'=>120000]]];
$b=[]; foreach([6,7,8,9,10,11,12,13,15] as $n) $b[]=$mk($n,'Perkuliahan','2025-09-29','2025-10-04');
$b[]=$mk(16,'Penggantian Jam Kuliah dan UAS','2025-12-08','2025-12-20'); $b[]=$mk(16,'Perkuliahan','2025-12-08','2025-12-20');
[$m,$cat]=R::susunMinggu($b);
$ok=function($n,$c){echo ($c?'OK   ':'GAGAL ').$n."\n";};
$ok('11 baris -> 10 minggu (minggu 16 ganda dihitung sekali)', count($m)===10 && array_key_last($m)===16);
$ok('catatan minggu ganda', $cat===['minggu 16 tercatat ganda di kalender Academia (isi sama), dihitung sekali'], $cat);
[$r,$rows]=R::uraiMinggu($m[6]);
$ok('ringkasan minggu', $r==['sks'=>17.0,'wajib'=>6.0,'lebih'=>11.0,'s100'=>6.0,'s50'=>4.0,'s0'=>1.0,'bruto'=>1110000,'pajak'=>55500,'netto'=>1054500]);
$ok('2 kelompok tarif, K-1 di atas', count($rows)===2 && $rows[0]['jenis']==='K-1' && $rows[1]['jenis']==='R');
$ok('K-1: 5 SKS 100%, wajib 0, 0% 0', $rows[0]['sks']==5 && $rows[0]['s100']==5 && $rows[0]['wajib']==0 && $rows[0]['s0']==0 && $rows[0]['bruto']==750000);
$ok('R: 12 SKS = wajib 6 + 100% 1 + 50% 4 + 0% 1', $rows[1]['sks']==12 && $rows[1]['wajib']==6 && $rows[1]['s100']==1 && $rows[1]['s50']==4 && $rows[1]['s0']==1 && $rows[1]['bruto']==360000);
$ok('pajak kelompok berjumlah pajak minggu', array_sum(array_column($rows,'pajak'))===55500);
$ok('jumlah SKS wajib+100+50+0 = SKS', array_sum(array_map(fn($x)=>$x['wajib']+$x['s100']+$x['s50']+$x['s0'],$rows))==17);

// --- penautan ke kelas (distribusi SKS + tarif) ---
$kl=fn($mk,$kelas,$sks,$tarif)=>['id'=>"id-$mk-$kelas",'mk'=>$mk,'kelas'=>$kelas,'jenis'=>'','ijk'=>'','sks'=>$sks,'tarif'=>$tarif,'ref'=>null];
$kelas=[$kl('Pra Produksi','5AMSU',3,150000),$kl('Desain Web','3ACIT',2,150000),$kl('Pengantar DKV','1A',2,120000),$kl('Pengantar DKV','1B',2,120000),$kl('Desain Web','3A',3,120000),$kl('Pra Produksi','5A',3,120000),$kl('Pra Produksi','5B',2,120000)];
$p=R::petakanKelas($rows,$kelas);
$ok('kelas cocok rekap -> 7 baris kelas', $p!==null && count($p)===7);
$ok('SKS wajib+100+50+0 tiap kelas = SKS kelas', $p!==null && array_reduce($p,fn($c,$x)=>$c && abs($x['wajib']+$x['s100']+$x['s50']+$x['s0']-$x['k']['sks'])<0.001,true));
$ok('bruto kelas berjumlah bruto rekap (1.110.000)', $p!==null && array_sum(array_column($p,'bruto'))===1110000);
$ok('pajak kelas berjumlah pajak rekap (55.500)', $p!==null && array_sum(array_column($p,'pajak'))===55500);
$ok('jumlah 100% / 50% / 0% / wajib sama dgn rekap (6/4/1/6)', $p!==null && array_sum(array_column($p,'s100'))==6 && array_sum(array_column($p,'s50'))==4 && array_sum(array_column($p,'s0'))==1 && array_sum(array_column($p,'wajib'))==6);
$ok('kelas bertarif tertinggi di atas', $p!==null && $p[0]['tarif']===150000 && end($p)['tarif']===120000);
// dua kelompok rekap bertarif sama (K-1 dan K-2 = 250.000), seperti kasus nyata
$g=fn($j,$t,$sks,$s100,$s50,$s0,$w)=>['jenis'=>$j,'tarif'=>$t,'sks'=>$sks,'s100'=>$s100,'s50'=>$s50,'s0'=>$s0,'wajib'=>$w,'bruto'=>(int)round($s100*$t+$s50*$t/2),'pajak'=>0];
$gr=[$g('K-3',300000,2,2,0,0,0),$g('K-1',250000,2,2,0,0,0),$g('K-2',250000,2,2,0,0,0),$g('R',160000,11,0,4,2,5)];
$kk=[$kl('A','1',2,300000),$kl('B','1',2,250000),$kl('C','1',2,250000),$kl('D','1',3,160000),$kl('E','1',2,160000),$kl('F','1',2,160000),$kl('G','1',2,160000),$kl('H','1',2,160000)];
$pp=R::petakanKelas($gr,$kk);
$ok('K-1 dan K-2 bertarif sama: 8 kelas tertaut', $pp!==null && count($pp)===8);
$ok('jumlah 100% = 6, 50% = 4, 0% = 2, wajib = 5', $pp!==null && array_sum(array_column($pp,'s100'))==6 && array_sum(array_column($pp,'s50'))==4 && array_sum(array_column($pp,'s0'))==2 && array_sum(array_column($pp,'wajib'))==5);
$ok('bruto kelas = bruto rekap (1.920.000)', $pp!==null && array_sum(array_column($pp,'bruto'))===(int)array_sum(array_column($gr,'bruto')));
// pemetaan minggu lewat tanggal (kasus ARIAWAN: rekap lebih awal satu nomor setelah minggu libur)
$wk=fn($n,$a,$z)=>['tgl_mulai'=>$a,'tgl_selesai'=>$z,'bruto_total'=>$n*1000];
$rk=[14=>$wk(14,'2025-05-19','2025-05-24'),15=>$wk(15,'2025-05-26','2025-05-31'),16=>$wk(16,'2025-06-10','2025-06-16')];
$kal=[['no'=>15,'dari'=>'2025-05-19','sampai'=>'2025-05-23'],['no'=>16,'dari'=>'2025-05-26','sampai'=>'2025-05-30'],['no'=>17,'dari'=>'2025-06-09','sampai'=>'2025-06-13']];
[$pm,$cm]=R::petakanMinggu($rk,$kal);
$ok('rekap minggu 14/15/16 dipasangkan ke kalender 15/16/17 lewat tanggal', array_keys($pm)===[15,16,17] && $pm[15]['bruto_total']===14000 && $pm[17]['bruto_total']===16000);
$ok('ada catatan penggeseran nomor', count($cm)===1 && str_contains($cm[0],'3 minggu'));
[$pn,$cn]=R::petakanMinggu($rk,[]);
$ok('tanpa kalender: nomor rekap dipakai apa adanya', array_keys($pn)===[14,15,16] && $cn===[]);
// kasus S2: rekap menghitung kelas team teaching dgn SKS penuh (2), distribusi membaginya (1)
$gr2=[$g('K-2',300000,2,2,0,0,0),$g('K-1',250000,4,4,0,0,0),$g('S2',220000,2,0,2,0,0),$g('R',160000,11,0,2,3,6)];
$tm=fn($mk,$sks,$penuh,$tarif)=>['id'=>"i-$mk",'mk'=>$mk,'kelas'=>'1','jenis'=>'','ijk'=>'','sks'=>$sks,'penuh'=>$penuh,'tim'=>true,'tarif'=>$tarif,'ref'=>null];
$k2=[$kl('A','1',2,300000),$kl('B','1',2,250000),$kl('C','1',2,250000),$tm('Komdat',1,2,220000),$kl('D','1',3,160000),$kl('E','1',2,160000),$kl('F','1',2,160000),$kl('G','1',2,160000),$kl('H','1',2,160000)];
$p2=R::petakanKelas($gr2,$k2);
$ok('team teaching S2 dihitung penuh: 9 kelas tertaut', $p2!==null && count($p2)===9);
$s2=$p2? array_values(array_filter($p2,fn($x)=>$x['k']['mk']==='Komdat'))[0]:null;
$ok('kelas S2: 2 SKS dgn 50% = 2', $s2!==null && $s2['k']['sks']==2 && $s2['s50']==2 && $s2['tarif']===220000);
$ok('bruto = bruto rekap', $p2!==null && array_sum(array_column($p2,'bruto'))===(int)array_sum(array_column($gr2,'bruto')));
$k3=$k2; $k3[3]['tim']=false;
$ok('tanpa team teaching & SKS tak cocok -> null', R::petakanKelas($gr2,$k3)===null);
// kasus nyata S2: tarif Personalia kelas Magister terbaca sebagai Reguler (160.000), padahal rekap menaruhnya di kelompok S2 (220.000)
$k4=$k2; $k4[3]['tarif']=160000; $k4[3]['prodi']='Magister Terapan - Teknik Elektro';
$p4=R::petakanKelas($gr2,$k4);
$ok('tarif kelas Magister salah terbaca: tetap tertaut ke kelompok S2 lewat jumlah SKS', $p4!==null && count($p4)===9);
$s4=$p4? array_values(array_filter($p4,fn($x)=>$x['k']['mk']==='Komdat'))[0]:null;
$ok('kelas Magister: tarif 220.000, 2 SKS di 50%', $s4!==null && $s4['tarif']===220000 && $s4['s50']==2 && $s4['k']['sks']==2);
$ok('bruto semua kelas = bruto rekap (kasus longgar)', $p4!==null && array_sum(array_column($p4,'bruto'))===(int)array_sum(array_column($gr2,'bruto')));
$k5=$k4; foreach($k5 as $i=>$x){ if(in_array($x['mk'],['A','B','C','Komdat'],true)) $k5[$i]['tarif']=160000; }
$ok('terlalu banyak kelas harus dipindah (>2) -> null', R::petakanKelas($gr2,$k5)===null);
// dosen Non PNS tanpa jabatan fungsional: tarif semua kelas tidak diketahui (null), dipasangkan lewat jenis kelas + jumlah SKS
$gn=[$g('K-1',250000,4,4,0,0,0),$g('R',130000,8,2,0,0,6)];
$kn=[['id'=>'1','mk'=>'A','kelas'=>'1A','jenis'=>'Kerja Sama','ijk'=>'','sks'=>2,'tarif'=>null,'prodi'=>'D3'],
     ['id'=>'2','mk'=>'B','kelas'=>'1B','jenis'=>'Kerja Sama','ijk'=>'','sks'=>2,'tarif'=>null,'prodi'=>'D3'],
     ['id'=>'3','mk'=>'C','kelas'=>'2A','jenis'=>'Reguler','ijk'=>'','sks'=>2,'tarif'=>null,'prodi'=>'D3'],
     ['id'=>'4','mk'=>'D','kelas'=>'2B','jenis'=>'Reguler','ijk'=>'','sks'=>3,'tarif'=>null,'prodi'=>'D3'],
     ['id'=>'5','mk'=>'E','kelas'=>'3A','jenis'=>'Reguler','ijk'=>'','sks'=>3,'tarif'=>null,'prodi'=>'D3']];
$pn=R::petakanKelas($gn,$kn);
$ok('semua tarif kelas tidak diketahui: tetap tertaut lewat jenis kelas + SKS', $pn!==null && count($pn)===5);
$kk=$pn? array_values(array_filter($pn,fn($x)=>$x['k']['mk']==='A'))[0]:null;
$ok('kelas Kerja Sama masuk kelompok K-1 (tarif 250.000)', $kk!==null && $kk['tarif']===250000);
$kr=$pn? array_values(array_filter($pn,fn($x)=>$x['k']['mk']==='D'))[0]:null;
$ok('kelas Reguler masuk kelompok R (tarif 130.000)', $kr!==null && $kr['tarif']===130000);
$kj=$kn; foreach($kj as $i=>$x){ $kj[$i]['jenis']=''; }
$ok('jenis kelas tidak dikenal dan tarif tidak ada (>2 kelas ditebak) -> null', R::petakanKelas($gn,$kj)===null);
// kasus nyata (Lektor Kepala): tarif Personalia tiap kelas berbeda dari tarif rekap, tiga kelas team teaching dihitung penuh oleh rekap
$ga=[$g('K-1',250000,3,3,0,0,0),$g('R',100000,12,12,0,0,0)];
$ka=[['id'=>'1','mk'=>'KPP','kelas'=>'8AJGU','jenis'=>'Reguler','ijk'=>'','sks'=>1.5,'penuh'=>3,'tim'=>true,'tarif'=>120000,'prodi'=>'Sarjana Terapan - Teknik Jalan - Kerjasama JGU'],
     ['id'=>'2','mk'=>'MK3','kelas'=>'6C','jenis'=>'Reguler','ijk'=>'','sks'=>2,'tarif'=>120000,'prodi'=>'Sarjana Terapan - Teknik Gedung'],
     ['id'=>'3','mk'=>'PTM','kelas'=>'4C','jenis'=>'Reguler','ijk'=>'','sks'=>2,'tarif'=>120000,'prodi'=>'Sarjana Terapan - Teknik Gedung'],
     ['id'=>'4','mk'=>'KPP','kelas'=>'8A','jenis'=>'Reguler','ijk'=>'','sks'=>1.5,'penuh'=>3,'tim'=>true,'tarif'=>120000,'prodi'=>'Sarjana Terapan - Teknik Jalan'],
     ['id'=>'5','mk'=>'KPP','kelas'=>'8B','jenis'=>'Reguler','ijk'=>'','sks'=>1.5,'penuh'=>3,'tim'=>true,'tarif'=>120000,'prodi'=>'Sarjana Terapan - Teknik Jalan'],
     ['id'=>'6','mk'=>'MK3','kelas'=>'6B','jenis'=>'Reguler','ijk'=>'','sks'=>2,'tarif'=>120000,'prodi'=>'Sarjana Terapan - Teknik Gedung']];
$pa=R::petakanKelas($ga,$ka);
$ok('tarif Personalia beda dari rekap + 3 kelas team teaching penuh: 6 kelas tertaut', $pa!==null && count($pa)===6);
$kj2=$pa? array_values(array_filter($pa,fn($x)=>$x['k']['kelas']==='8AJGU'))[0]:null;
$ok('kelas Kerjasama JGU masuk K-1 dengan 3 SKS (penuh) dan tarif rekap 250.000', $kj2!==null && $kj2['tarif']===250000 && $kj2['k']['sks']==3);
$ok('bruto semua kelas = bruto rekap (kasus Lektor Kepala)', $pa!==null && array_sum(array_column($pa,'bruto'))===(int)array_sum(array_column($ga,'bruto')));
// tidak cocok -> null (jatuh ke tampilan per kelompok)
$salah=$kelas; $salah[6]['sks']=3;
$ok('SKS kelas tidak sama dgn rekap -> null', R::petakanKelas($rows,$salah)===null);
$tanpa=$kelas; $tanpa[2]['tarif']=null;
$pt=R::petakanKelas($rows,$tanpa);
$ok('satu kelas tanpa tarif tetap tertaut lewat jumlah SKS (cadangan)', $pt!==null && count($pt)===7 && array_sum(array_column($pt,'bruto'))===1110000);
$ok('tarif kelas tidak ada di rekap -> null', R::petakanKelas($rows,array_map(fn($k)=>['tarif'=>$k['tarif']===120000?110000:$k['tarif']]+$k,$kelas))===null);
$rows0=$rows; $rows0[]=['jenis'=>'X','tarif'=>110000,'sks'=>0,'s100'=>0,'s50'=>0,'s0'=>0,'wajib'=>0,'bruto'=>0,'pajak'=>0];
$p0=R::petakanKelas($rows0,$kelas);
$ok('kelompok rekap ber-SKS 0 (tarif tanpa kelas) tidak error', $p0!==null && count($p0)===7);
$ok('tanpa kelas -> null', R::petakanKelas($rows,[])===null);
// bentuk dibungkus {data:[...]} dan baris tanpa nomor minggu
[$m2,$c2]=R::susunMinggu(['data'=>[$mk(6,'Perkuliahan','a','b'), ['nm_kat_kalender'=>'UAS']]]);
$ok('dibungkus data + baris tanpa minggu dilewati', count($m2)===1 && $c2===['baris rekap tanpa nomor minggu dilewati']);
}
