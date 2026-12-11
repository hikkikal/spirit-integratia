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
// tidak cocok -> null (jatuh ke tampilan per kelompok)
$salah=$kelas; $salah[6]['sks']=3;
$ok('SKS kelas tidak sama dgn rekap -> null', R::petakanKelas($rows,$salah)===null);
$tanpa=$kelas; $tanpa[2]['tarif']=null;
$ok('kelas tanpa tarif -> null', R::petakanKelas($rows,$tanpa)===null);
$ok('tarif kelas tidak ada di rekap -> null', R::petakanKelas($rows,array_map(fn($k)=>['tarif'=>$k['tarif']===120000?110000:$k['tarif']]+$k,$kelas))===null);
$rows0=$rows; $rows0[]=['jenis'=>'X','tarif'=>110000,'sks'=>0,'s100'=>0,'s50'=>0,'s0'=>0,'wajib'=>0,'bruto'=>0,'pajak'=>0];
$p0=R::petakanKelas($rows0,$kelas);
$ok('kelompok rekap ber-SKS 0 (tarif tanpa kelas) tidak error', $p0!==null && count($p0)===7);
$ok('tanpa kelas -> null', R::petakanKelas($rows,[])===null);
// bentuk dibungkus {data:[...]} dan baris tanpa nomor minggu
[$m2,$c2]=R::susunMinggu(['data'=>[$mk(6,'Perkuliahan','a','b'), ['nm_kat_kalender'=>'UAS']]]);
$ok('dibungkus data + baris tanpa minggu dilewati', count($m2)===1 && $c2===['baris rekap tanpa nomor minggu dilewati']);
}
