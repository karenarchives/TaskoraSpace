<?php
function agendaKalender(int $awal, int $akhir): array {
  global $uid;
  $items=[];
  foreach(all("SELECT a.id,a.judul,a.jenis,a.mulai_epoch waktu,a.selesai_epoch,a.lokasi,a.detail,COALESCE(m.nama,'') nama
      FROM agenda a LEFT JOIN mata_kuliah m ON m.id=a.mk_id
      WHERE a.mahasiswa_id=? AND a.mulai_epoch>=? AND a.mulai_epoch<? ORDER BY a.mulai_epoch",$uid,$awal,$akhir) as $a) {
    $items[]=['waktu'=>(int)$a['waktu'],'judul'=>$a['judul'],'jenis'=>$a['jenis'],'nama'=>$a['nama'],'lokasi'=>$a['lokasi'],'detail'=>$a['detail'],'id'=>(int)$a['id'],'status'=>''];
  }
  foreach(all("SELECT t.id,t.judul,t.deadline_epoch waktu,t.status,m.nama
      FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id
      WHERE m.mahasiswa_id=? AND t.deadline_epoch>=? AND t.deadline_epoch<? ORDER BY t.deadline_epoch",$uid,$awal,$akhir) as $t) {
    $items[]=['waktu'=>(int)$t['waktu'],'judul'=>$t['judul'],'jenis'=>'tugas','nama'=>$t['nama'],'lokasi'=>'','detail'=>'','id'=>(int)$t['id'],'status'=>$t['status']];
  }
  foreach(all("SELECT t.id,t.judul,t.deadline_epoch waktu,t.status,k.nama kelompok,m.nama anggota
      FROM tugas_kelompok t JOIN kelompok_belajar k ON k.id=t.kelompok_id
      JOIN anggota_kelompok a ON a.kelompok_id=k.id AND a.mahasiswa_id=?
      JOIN mahasiswa m ON m.id=t.ditugaskan_ke
      WHERE t.deadline_epoch>=? AND t.deadline_epoch<? ORDER BY t.deadline_epoch",$uid,$awal,$akhir) as $t) {
    $items[]=['waktu'=>(int)$t['waktu'],'judul'=>$t['judul'],'jenis'=>'tugas_kelompok','nama'=>$t['kelompok'],
      'lokasi'=>'','detail'=>'Ditugaskan kepada '.$t['anggota'],'id'=>(int)$t['id'],'status'=>$t['status']];
  }
  $jadwal=all("SELECT j.id,j.hari,j.jam_mulai,j.jam_selesai,j.ruangan,m.nama
      FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id
      WHERE m.mahasiswa_id=? ORDER BY j.hari,j.jam_mulai",$uid);
  for($tanggal=$awal;$tanggal<$akhir;$tanggal=strtotime('+1 day',$tanggal)) {
    $hari=(int)date('N',$tanggal);
    foreach($jadwal as $j) if((int)$j['hari']===$hari) {
      [$jam,$menit]=array_map('intval',explode(':',$j['jam_mulai']));
      $waktu=strtotime(date('Y-m-d',$tanggal).' '.sprintf('%02d:%02d',$jam,$menit));
      $items[]=['waktu'=>$waktu,'judul'=>'Kuliah','jenis'=>'kuliah','nama'=>$j['nama'],'lokasi'=>$j['ruangan'],'detail'=>'','id'=>(int)$j['id'],'status'=>''];
    }
  }
  usort($items,fn($a,$b)=>$a['waktu']<=>$b['waktu']);
  return $items;
}

function kartuKalender(int $hari): string {
  $awal=strtotime(date('Y-m-d'));
  $akhir=strtotime('+'.max(1,$hari).' days',$awal);
  $items=agendaKalender($awal,$akhir);
  if(!$items) return '<p class=kosong>Tidak ada agenda, kuliah, atau deadline dalam periode ini.</p>';
  $html='<div class=kalender-ringkas>';
  foreach($items as $item) {
    $label=$item['jenis']==='ujian'?'Ujian':($item['jenis']==='agenda'?'Agenda':($item['jenis']==='tugas_kelompok'?'Tugas kelompok':($item['jenis']==='tugas'?'Tugas':'Kuliah')));
    $html.='<article class="kalender-item '.e($item['jenis']).'"><time datetime="'.date('c',$item['waktu']).'">'.date('D, d M · H:i',$item['waktu']).'</time><strong>'.e($item['judul']==='Kuliah'?$item['nama']:$item['judul']).'</strong><small>'.$label.($item['nama']&&$item['jenis']!=='kuliah'?' · '.e($item['nama']):'').($item['lokasi']?' · '.e($item['lokasi']):'').'</small></article>';
  }
  return $html.'</div>';
}

function halamanKalender(): void {
  global $uid,$mk;
  $bulan=$_GET['bulan']??date('Y-m');
  if(!is_string($bulan)||!preg_match('/^\d{4}-\d{2}$/D',$bulan)||!checkdate((int)substr($bulan,5,2),1,(int)substr($bulan,0,4))) $bulan=date('Y-m');
  $awal=strtotime($bulan.'-01');
  $akhir=strtotime('+1 month',$awal);
  $items=agendaKalender($awal,$akhir);
  $perTanggal=[];
  foreach($items as $item) $perTanggal[date('Y-m-d',$item['waktu'])][]=$item;
  $namaBulan=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
  $prev=date('Y-m',strtotime('-1 month',$awal));
  $next=date('Y-m',$akhir);
  $html='<div class=bulan-nav><a href="?p=kalender&amp;bulan='.e($prev).'">← Sebelumnya</a><h2>'.$namaBulan[(int)date('n',$awal)-1].' '.date('Y',$awal).'</h2><a href="?p=kalender&amp;bulan='.e($next).'">Berikutnya →</a></div>';
  $html.='<div class=kalender-grid role=grid aria-label="Kalender akademik bulan '.e($bulan).'">';
  foreach(['Sen','Sel','Rab','Kam','Jum','Sab','Min'] as $nama) $html.='<div class=kalender-weekday role=columnheader>'. $nama .'</div>';
  $mulaiGrid=strtotime('-'.((int)date('N',$awal)-1).' days',$awal);
  $hariTerakhir=strtotime('-1 day',$akhir);
  $akhirGrid=strtotime('+'.(8-(int)date('N',$hariTerakhir)).' days',$hariTerakhir);
  for($tanggal=$mulaiGrid;$tanggal<$akhirGrid;$tanggal=strtotime('+1 day',$tanggal)) {
    $key=date('Y-m-d',$tanggal);
    $kelas='kalender-day';
    if(date('Y-m',$tanggal)!==$bulan) $kelas.=' luar-bulan';
    if($key===date('Y-m-d')) $kelas.=' hari-ini';
    $html.='<section class="'.$kelas.'" role=gridcell><b>'.date('j',$tanggal).'</b>';
    foreach(array_slice($perTanggal[$key]??[],0,4) as $item) {
      $label=$item['jenis']==='ujian'?'Ujian':($item['jenis']==='agenda'?'Agenda':($item['jenis']==='tugas_kelompok'?'Tugas kelompok':($item['jenis']==='tugas'?'Tugas':'Kuliah')));
      $judul=$item['jenis']==='kuliah'?$item['nama']:$item['judul'];
      $html.='<div class="kalender-event '.e($item['jenis']).'"><time>'.date('H:i',$item['waktu']).'</time> '.e($judul).'<small>'.$label.($item['status']==='selesai'?' · selesai':'').'</small>';
      if($item['jenis']==='agenda'||$item['jenis']==='ujian') $html.=hapus('hapus_agenda',$item['id']);
      $html.='</div>';
    }
    $jumlah=count($perTanggal[$key]??[]);
    if($jumlah>4) $html.='<small>+'.($jumlah-4).' kegiatan lainnya</small>';
    $html.='</section>';
  }
  $html.='</div>';
  $pilihan='<label>Mata kuliah (opsional)<select name=mk><option value=0>Umum';
  foreach($mk as $m) $pilihan.='<option value='.(int)$m['id'].'>'.e($m['nama']);
  $pilihan.='</select></label>';
  $formAgenda=form('agenda',$pilihan.
    '<label>Jenis<select name=jenis><option value=agenda>Agenda<option value=ujian>Ujian</select></label>'.
    input('Nama kegiatan','judul').input('Mulai','mulai','datetime-local').input('Selesai','selesai','datetime-local').
    input('Lokasi','lokasi','text','',false).input('Catatan tambahan','detail','text','',false),'Simpan');
  echo lipat('Tambah agenda atau ujian',$formAgenda).$html;
}

function pengingatKalender(): array {
  global $uid;
  $now=time(); $out=[];
  foreach(all("SELECT id,judul,mulai_epoch FROM agenda WHERE mahasiswa_id=? AND mulai_epoch>? AND mulai_epoch<=? ORDER BY mulai_epoch",$uid,$now,$now+86400) as $a) {
    $sisa=(int)$a['mulai_epoch']-$now;
    $waktu=$sisa<=7200?'dalam '.max(1,(int)ceil($sisa/60)).' menit':'besok';
    $tahap=$sisa<=7200?'H2':'H1';
    $out[]=['key'=>'agenda-'.$a['id'].'-'.$tahap.'-'.$a['mulai_epoch'],
      'text'=>($sisa<=7200?'Segera: ':'Agenda mendatang: ').$a['judul'].' ('.$waktu.')'];
  }
  return $out;
}

function skripKalender(): void {
  echo '<style>
    .kalender-ringkas{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}
    .kalender-item,.kalender-day{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:10px}
    .kalender-item{display:grid;gap:4px}.kalender-item time{color:var(--muted);font-size:.78rem}
    .bulan-nav{display:flex;align-items:center;justify-content:space-between;gap:12px}.bulan-nav h2{margin:12px 0}
    .kalender-grid{display:grid;grid-template-columns:repeat(7,minmax(105px,1fr));gap:6px;overflow-x:auto}
    .kalender-weekday{padding:7px;text-align:center;color:var(--muted);font-weight:700}
    .kalender-day{min-height:120px}.kalender-day> b{display:block;margin-bottom:6px}.kalender-day.luar-bulan{opacity:.52}
    .kalender-day.hari-ini{border-color:var(--blue);box-shadow:inset 0 0 0 1px var(--blue)}
    .kalender-event{margin:5px 0;padding:5px;border-radius:7px;background:var(--tint);font-size:.78rem;overflow-wrap:anywhere}
    .kalender-event time{font-weight:700}.kalender-event small{display:block}.kalender-event.ujian{border-left:3px solid #e4b85e}
    .kalender-event.agenda{border-left:3px solid var(--green)}.kalender-event.tugas{border-left:3px solid var(--red)}
    .kalender-event.kuliah{border-left:3px solid var(--blue)}.kalender-event.tugas_kelompok{border-left:3px solid #6b62f2}.kalender-event .aksi{margin:3px 0}
    .kalender-event .aksi button{padding:2px 6px;font-size:.72rem}
    .pomo-panel{margin:18px 0;padding:24px;border:1px solid var(--line);border-radius:18px;background:linear-gradient(135deg,var(--card),var(--tint));text-align:center}
    .pomo-panel h2{margin:8px 0}.pomo-panel #pomoClock{display:block;margin:10px 0;color:var(--blue);font-size:clamp(3.2rem,10vw,6rem);font-variant-numeric:tabular-nums;letter-spacing:-.06em;line-height:1.1}
    .pomo-actions{display:flex;justify-content:center;flex-wrap:wrap;gap:8px}.stat-card .stat-label{display:block;color:var(--muted);font-size:.84rem}
    @media(max-width:760px){.kalender-grid{grid-template-columns:repeat(7,minmax(92px,1fr))}.kalender-day{min-height:100px}.bulan-nav h2{font-size:1rem}}
  </style>';
}
