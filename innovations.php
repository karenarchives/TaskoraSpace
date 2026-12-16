<?php

run("CREATE TABLE IF NOT EXISTS inovasi_pengaturan (
  mahasiswa_id INT NOT NULL PRIMARY KEY,
  campus_mode TINYINT(1) NOT NULL DEFAULT 0,
  campus_label VARCHAR(120) NOT NULL DEFAULT '',
  buffer_hours SMALLINT UNSIGNED NOT NULL DEFAULT 24,
  FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE
) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS kapsul_waktu (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  mahasiswa_id INT NOT NULL,
  judul VARCHAR(120) NOT NULL,
  pesan TEXT NOT NULL,
  dibuat_epoch BIGINT NOT NULL,
  buka_epoch BIGINT NOT NULL,
  dibuka_epoch BIGINT NULL,
  INDEX idx_kapsul_user_buka (mahasiswa_id,buka_epoch),
  FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE
) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS usulan_pemulihan (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  mahasiswa_id INT NOT NULL,
  tugas_id INT NOT NULL,
  deadline_awal BIGINT NOT NULL,
  deadline_usulan BIGINT NOT NULL,
  dibuat_epoch BIGINT NOT NULL,
  status ENUM('diusulkan','diterapkan','ditolak') NOT NULL DEFAULT 'diusulkan',
  diterapkan_epoch BIGINT NULL,
  INDEX idx_pemulihan_user_status (mahasiswa_id,status,dibuat_epoch),
  FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE,
  FOREIGN KEY (tugas_id) REFERENCES tugas(id) ON DELETE CASCADE
) ENGINE=InnoDB");

function renderInovasi(int $uid): void {
  $pref=all("SELECT campus_mode,campus_label,buffer_hours FROM inovasi_pengaturan WHERE mahasiswa_id=?",$uid)[0]
    ?? ['campus_mode'=>0,'campus_label'=>'','buffer_hours'=>24];
  $campusActive=(int)$pref['campus_mode']===1;
  $bufferHours=(int)$pref['buffer_hours'];
  $now=time();
  echo innovationStyles();
  echo '<h2>Ruang inovasi Taskora</h2><p>Fitur ini merangkum data kuliah yang sudah kamu simpan. Jika belum ada catatan atau aktivitas, Taskora akan menampilkan keadaan kosong—bukan membuat data contoh.</p>';
  echo '<nav class=innovation-nav aria-label="Bagian inovasi"><a href="#cuaca">Cuaca akademik</a><a href="#radar">Deadline Radar</a><a href="#prioritas">Keputusan</a><a href="#buffer">Smart Buffer</a><a href="#capsule">Time Capsule</a><a href="#replay">Semester Replay</a><a href="#vault">Knowledge Vault</a><a href="#kampus">Campus Mode</a><a href="#recovery">Recovery Planner</a></nav>';

  $dayStart=strtotime('today');
  $dayEnd=strtotime('tomorrow',$dayStart);
  $dueToday=all("SELECT COUNT(*) jumlah FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.status='belum' AND t.deadline_epoch<?",$uid,$dayEnd);
  $dueGroup=all("SELECT COUNT(*) jumlah FROM tugas_kelompok t JOIN anggota_kelompok a ON a.kelompok_id=t.kelompok_id AND a.mahasiswa_id=? WHERE t.status='belum' AND t.deadline_epoch<?",$uid,$dayEnd);
  $todayCalendar=array_values(array_filter(agendaKalender($dayStart,$dayEnd),fn($item)=>in_array($item['jenis'],['kuliah','agenda','ujian'],true)));
  $todayTasks=(int)$dueToday[0]['jumlah']+(int)$dueGroup[0]['jumlah'];
  $workUnits=$todayTasks*2+count($todayCalendar);
  $weather=$workUnits===0?'Cerah':($workUnits<=3?'Ringan':($workUnits<=6?'Padat':'Sangat padat'));
  $weatherText=$todayTasks.' tugas aktif dengan tenggat hari ini atau sebelumnya; '.count($todayCalendar).' jadwal kuliah/agenda hari ini. Skor beban transparan: setiap tugas bernilai 2, setiap jadwal bernilai 1.';
  echo '<section class="innovation-card weather-card" id=cuaca><div><span class=innovation-kicker>Academic Weather · Hari ini</span><h2>'.e($weather).'</h2><p>'.e($weatherText).'</p></div><div class=weather-score aria-label="Skor beban hari ini">'.(int)$workUnits.'<small>poin beban</small></div></section>';
  if($campusActive) {
    echo '<section class="innovation-card campus-quick-view"><div class=innovation-heading><div><span class=innovation-kicker>Campus Mode aktif'.($pref['campus_label']?' · '.e($pref['campus_label']):'').'</span><h2>Ringkasan cepat kampus hari ini</h2><p>Mode manual ini menonjolkan jadwal hari ini tanpa membaca lokasi perangkat.</p></div><a href="?p=jadwal">Jadwal lengkap</a></div>';
    if(!$todayCalendar) echo '<p class=kosong>Tidak ada kuliah atau agenda tersimpan untuk hari ini.</p>';
    else {
      echo '<div class=radar-grid>';
      foreach(array_slice($todayCalendar,0,6) as $item)
        echo '<article class=radar-day><strong>'.e(date('H:i',$item['waktu'])).' · '.e($item['judul']==='Kuliah'?$item['nama']:$item['judul']).'</strong><small>'.e(($item['lokasi']?:'Lokasi belum diisi').($item['jenis']==='kuliah'?' · Kuliah':' · '.ucfirst($item['jenis']))).'</small></article>';
      echo '</div>';
    }
    echo '<p class=pintas><a href="?p=tugas">Tinjau tugas</a><a href="?p=kalender">Buka kalender</a><a href="?p=fokus">Mulai sesi fokus</a></p></section>';
  }

  $radarItems=agendaKalender($now,$now+14*86400);
  $radarItems=array_values(array_filter($radarItems,fn($item)=>$item['jenis']!=='kuliah'&&($item['status']!=='selesai')));
  $radarDays=[];
  foreach($radarItems as $item) $radarDays[date('Y-m-d',$item['waktu'])][]=$item;
  echo '<section class="innovation-card" id=radar><div class=innovation-heading><div><span class=innovation-kicker>Deadline Radar · 14 hari</span><h2>Peta tenggat dan agenda</h2><p>Tugas, agenda, dan ujian diambil dari Kalender dan data tugas yang sudah ada.</p></div><a href="?p=kalender">Buka kalender</a></div>';
  if(!$radarDays) echo '<p class=kosong>Tidak ada deadline atau agenda mendatang dalam 14 hari.</p>';
  else {
    echo '<div class=radar-grid>';
    foreach($radarDays as $date=>$items) {
      echo '<article class=radar-day><strong>'.e(date('D, d M',strtotime($date))).'</strong><small>'.count($items).' kegiatan</small>';
      foreach($items as $item) {
        $type=$item['jenis']==='tugas'?'Tugas':($item['jenis']==='tugas_kelompok'?'Tugas kelompok':($item['jenis']==='ujian'?'Ujian':'Agenda'));
        $title=$item['judul'];
        echo '<div class=radar-item><time>'.e(date('H:i',$item['waktu'])).'</time><span>'.e($title).'</span><small>'.e($type.($item['nama']?' · '.$item['nama']:'')).'</small></div>';
      }
      echo '</article>';
    }
    echo '</div>';
  }
  echo '</section>';

  $recommended=fokusTugas(5);
  echo '<section class="innovation-card" id=prioritas><div class=innovation-heading><div><span class=innovation-kicker>Decision Assistant · Tanpa AI</span><h2>Mulai dari yang paling mendesak</h2><p>Urutan mengikuti rumus Taskora: skor urgensi deadline 10–100 ditambah bobot prioritas (rendah +0, sedang +15, tinggi +30). Tidak ada keputusan tersembunyi.</p></div><a href="?p=tugas&amp;urut=skor">Semua tugas</a></div>';
  if(!$recommended) echo '<p class=kosong>Belum ada tugas aktif untuk diprioritaskan.</p>';
  else {
    echo '<ol class=decision-list>';
    foreach($recommended as $task) {
      $urgency=urgensi((int)$task['deadline_epoch']);
      $priorityBonus=[1=>0,2=>15,3=>30][(int)$task['prioritas']]??15;
      echo '<li><div><strong>'.e($task['judul']).'</strong><small>'.e($task['nama']).' · deadline '.e(date('d-m-Y H:i',(int)$task['deadline_epoch'])).'</small></div><span>'.(int)$task['skor'].' poin</span><small>Urgensi '.$urgency.' + prioritas '.$priorityBonus.' · '.e(saranSkor((int)$task['skor'])).'</small></li>';
    }
    echo '</ol>';
  }
  echo '</section>';

  echo '<section class="innovation-card" id=buffer><div class=innovation-heading><div><span class=innovation-kicker>Smart Buffer · target pribadi</span><h2>Berikan dirimu waktu cadangan</h2><p>Target di bawah adalah pengingat pribadi lebih awal. Deadline tugas asli tidak diubah.</p></div></div>';
  $bufferTasks=all("SELECT t.id,t.judul,t.deadline_epoch,t.prioritas,m.nama FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.status='belum' AND t.deadline_epoch>? ORDER BY t.deadline_epoch LIMIT 30",$uid,$now);
  $bufferRows=[];
  foreach($bufferTasks as $task) {
    $target=(int)$task['deadline_epoch']-$bufferHours*3600;
    $bufferRows[]=[e($task['judul']).'<br><small>'.e($task['nama']).'</small>',date('d-m-Y H:i',(int)$task['deadline_epoch']),date('d-m-Y H:i',$target),$bufferHours.' jam sebelum deadline'];
  }
  echo '<p>Cadangan saat ini: <strong>'.$bufferHours.' jam</strong>. Ubah di pengaturan Campus Mode di bawah.</p>'.table(['Tugas','Deadline sebenarnya','Target pribadi','Aturan'],$bufferRows,'Belum ada tugas aktif mendatang untuk diberi target cadangan.').'</section>';

  $capsules=all("SELECT id,judul,pesan,dibuat_epoch,buka_epoch,dibuka_epoch FROM kapsul_waktu WHERE mahasiswa_id=? ORDER BY buka_epoch DESC,id DESC",$uid);
  foreach($capsules as $capsule) if((int)$capsule['buka_epoch']<=$now && $capsule['dibuka_epoch']===null)
    run("UPDATE kapsul_waktu SET dibuka_epoch=? WHERE id=? AND mahasiswa_id=? AND dibuka_epoch IS NULL",$now,$capsule['id'],$uid);
  $unlockMin=date('Y-m-d\TH:i',$now+60);
  $capsuleForm=form('buat_kapsul',input('Judul untuk dirimu nanti','judul_kapsul').'<label>Pesan pribadi<textarea name=pesan_kapsul rows=4 maxlength=5000 required></textarea></label>'.input('Buka setelah','buka_kapsul','datetime-local',$unlockMin),'Simpan kapsul');
  echo '<section class="innovation-card" id=capsule><div class=innovation-heading><div><span class=innovation-kicker>Time Capsule · privat</span><h2>Pesan untuk dirimu di masa depan</h2><p>Hanya akunmu yang dapat melihat dan menghapus kapsul ini. Pesan tetap terkunci sampai waktunya tiba.</p></div></div>'.$capsuleForm;
  if(!$capsules) echo '<p class=kosong>Belum ada kapsul. Tulis pesan pertama untuk dirimu nanti.</p>';
  else {
    echo '<div class=capsule-grid>';
    foreach($capsules as $capsule) {
      $isOpen=(int)$capsule['buka_epoch']<=$now;
      echo '<article class=capsule-item><div><strong>'.e($capsule['judul']).'</strong><small>'.($isOpen?'Tersedia sejak ':'Terkunci sampai ').e(date('d-m-Y H:i',(int)$capsule['buka_epoch'])).'</small></div>';
      if($isOpen) echo '<p>'.nl2br(e($capsule['pesan'])).'</p>';
      else echo '<p>Pesan ini disimpan secara privat dan belum dapat dibuka.</p>';
      echo form('hapus_kapsul','<input type=hidden name=id value='.(int)$capsule['id'].'>','Hapus','aksi capsule-delete').'</article>';
    }
    echo '</div>';
  }
  echo '</section>';

  $term=$_GET['semester']??date('Y').(date('n')<=6?'-S1':'-S2');
  if(!is_string($term)||!preg_match('/^\d{4}-S[12]$/D',$term)) $term=date('Y').(date('n')<=6?'-S1':'-S2');
  [$termYear,$termHalf]=explode('-',$term);
  $termStart=$termHalf==='S1'?$termYear.'-01-01':$termYear.'-07-01';
  $termEnd=$termHalf==='S1'?$termYear.'-07-01':($termYear+1).'-01-01';
  $termStartEpoch=strtotime($termStart); $termEndEpoch=strtotime($termEnd);
  $snapshots=all("SELECT r.mk_id,r.tanggal,r.hadir,r.total_absen,r.tugas_selesai,r.tugas_belum,m.nama FROM riwayat_laporan r JOIN mata_kuliah m ON m.id=r.mk_id WHERE m.mahasiswa_id=? AND r.tanggal>=? AND r.tanggal<? ORDER BY r.tanggal DESC,r.mk_id",$uid,$termStart,$termEnd);
  $latestByCourse=[];
  foreach($snapshots as $snapshot) if(!isset($latestByCourse[(int)$snapshot['mk_id']])) $latestByCourse[(int)$snapshot['mk_id']]=$snapshot;
  $snapshotDone=0; $snapshotActive=0;
  foreach($latestByCourse as $snapshot) {
    $snapshotDone+=(int)$snapshot['tugas_selesai']; $snapshotActive+=(int)$snapshot['tugas_belum'];
  }
  $semesterAttendance=all("SELECT COUNT(*) total,SUM(a.status='hadir') hadir FROM absensi a JOIN jadwal_kuliah j ON j.id=a.jadwal_id JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.mahasiswa_id=? AND a.tanggal>=? AND a.tanggal<?",$uid,$termStart,$termEnd)[0];
  $semesterTasks=all("SELECT t.status,COUNT(*) jumlah FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.deadline_epoch>=? AND t.deadline_epoch<? GROUP BY t.status",$uid,$termStartEpoch,$termEndEpoch);
  $semesterTaskCounts=['belum'=>0,'selesai'=>0];
  foreach($semesterTasks as $row) $semesterTaskCounts[$row['status']]=(int)$row['jumlah'];
  $semesterFocus=all("SELECT COALESCE(SUM(durasi_detik),0) total,COUNT(*) jumlah FROM sesi_fokus WHERE mahasiswa_id=? AND status='selesai' AND mulai_epoch>=? AND mulai_epoch<?",$uid,$termStartEpoch,$termEndEpoch)[0];
  $years=[];
  for($year=(int)date('Y');$year>=(int)date('Y')-3;$year--) $years[]=$year;
  $termOptions='';
  foreach($years as $year) foreach(['S1'=>'Semester 1 (Jan–Jun)','S2'=>'Semester 2 (Jul–Des)'] as $half=>$label) {
    $value=$year.'-'.$half;
    $termOptions.='<option value="'.e($value).'"'.($value===$term?' selected':'').'>'.$year.' · '.$label.'</option>';
  }
  echo '<section class="innovation-card" id=replay><div class=innovation-heading><div><span class=innovation-kicker>Semester Replay · ringkasan nyata</span><h2>Perjalanan akademikmu</h2><p>Absensi dan sesi fokus dihitung dari tanggal kegiatan. Status tugas saat ini dikelompokkan menurut deadline semester.</p></div></div><form method=get class=baris><input type=hidden name=p value=inovasi><label>Pilih periode<select name=semester>'.$termOptions.'</select></label><button>Lihat ringkasan</button></form>';
  echo '<div class=stat-grid><article><small>Kehadiran tercatat</small><strong>'.(int)($semesterAttendance['hadir']??0).'/'.(int)($semesterAttendance['total']??0).'</strong><span>Absensi '.e($termStart).' s.d. sebelum '.e($termEnd).'</span></article><article><small>Tugas berdeadline di periode</small><strong>'.($semesterTaskCounts['selesai']+$semesterTaskCounts['belum']).'</strong><span>'.(int)$semesterTaskCounts['selesai'].' selesai · '.(int)$semesterTaskCounts['belum'].' aktif saat ini</span></article><article><small>Sesi fokus</small><strong>'.(int)$semesterFocus['jumlah'].'</strong><span>'.floor((int)$semesterFocus['total']/3600).' jam '.floor(((int)$semesterFocus['total']%3600)/60).' menit tercatat</span></article><article><small>Snapshot progres terakhir</small><strong>'.count($latestByCourse).' mata kuliah</strong><span>'.(int)$snapshotDone.' tugas selesai · '.(int)$snapshotActive.' masih aktif pada snapshot</span></article></div>';
  if(!$semesterAttendance['total']&&!$semesterTaskCounts['selesai']&&!$semesterTaskCounts['belum']&&!$semesterFocus['jumlah']&&!$latestByCourse)
    echo '<p class=kosong>Belum ada aktivitas tercatat pada periode ini. Ringkasan akan terisi setelah absensi, tugas, atau sesi fokus tersimpan.</p>';
  else echo '<p class=alarm-hint>Snapshot lama hanya tersedia sejak pencatatan harian mulai digunakan; tidak ada riwayat penyelesaian tugas yang direka ulang.</p>';
  echo '</section>';

  $query=$_GET['vault_q']??'';
  $query=is_string($query)?trim(substr($query,0,300)):'';
  $notes=all("SELECT c.id,c.isi,c.kategori,c.tanggal,c.dibuat,c.link,m.nama FROM catatan c JOIN mata_kuliah m ON m.id=c.mk_id WHERE m.mahasiswa_id=? AND (?='' OR LOCATE(?,c.isi)>0 OR LOCATE(?,c.kategori)>0 OR LOCATE(?,m.nama)>0) ORDER BY c.tanggal DESC,c.dibuat DESC LIMIT 50",$uid,$query,$query,$query,$query);
  echo '<section class="innovation-card" id=vault><div class=innovation-heading><div><span class=innovation-kicker>Personal Knowledge Vault</span><h2>Cari kembali materi yang kamu simpan</h2><p>Pencarian membaca catatan yang sudah ada di menu Catatan, tanpa membuat salinan.</p></div><a href="?p=catatan#tambah">Tambah catatan</a></div><form method=get class=baris><input type=hidden name=p value=inovasi><label>Kata kunci<input type=search name=vault_q maxlength=100 value="'.e($query).'" placeholder="Materi, mata kuliah, atau kategori"></label><button>Cari</button></form>';
  if(!$notes) echo '<p class=kosong>'.($query?'Tidak ada catatan yang cocok.':'Belum ada catatan di arsip pengetahuan. Tambahkan materi dari menu Catatan.').'</p>';
  else {
    echo '<div class=knowledge-list>';
    foreach($notes as $note) echo '<article><div><strong>'.e($note['kategori']).' · '.e($note['nama']).'</strong><small>'.e($note['tanggal']??date('Y-m-d',(int)$note['dibuat'])).'</small></div><p>'.nl2br(e($note['isi'])).'</p>'.($note['link']?'<a href="'.e($note['link']).'" target=_blank rel=noopener>Buka materi</a>':'').'</article>';
    echo '</div>';
  }
  echo '</section>';

  $settingsFields='<label class=innovation-check><input type=checkbox name=campus_mode value=1'.($campusActive?' checked':'').'> Aktifkan Campus Mode</label>'
    .input('Label lokasi kampus (opsional)','campus_label','text',(string)$pref['campus_label'],false)
    .'<small>Mode ini sepenuhnya manual; Taskora tidak meminta izin lokasi dan tidak melacak posisi.</small>'
    .'<label>Target waktu cadangan (jam sebelum deadline)<input name=buffer_hours type=number min=1 max=168 value='.$bufferHours.' required></label>';
  echo '<section class="innovation-card" id=kampus><div class=innovation-heading><div><span class=innovation-kicker>Campus Mode · manual</span><h2>'.($campusActive?'Mode kampus aktif':'Atur tampilan saat di kampus').'</h2><p>'.($campusActive?'Kamu mengaktifkan mode ini secara manual'.($pref['campus_label']?' untuk '.e($pref['campus_label']):'').'.':'Aktifkan sendiri ketika kamu ingin ringkasan khusus kampus.').'</p></div></div>'.form('simpan_pengaturan_inovasi',$settingsFields,'Simpan preferensi').'<p class=alarm-hint>Campus Mode hanya menyimpan pilihan manual dan label opsional. Tidak ada GPS atau pelacakan lokasi.</p></section>';

  $overdue=all("SELECT t.id,t.judul,t.deadline_epoch,m.nama FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.status='belum' AND t.deadline_epoch<? ORDER BY t.deadline_epoch LIMIT 30",$uid,$now);
  $proposals=all("SELECT r.id,r.tugas_id,r.deadline_awal,r.deadline_usulan,r.dibuat_epoch,r.status,t.judul,m.nama,t.deadline_epoch FROM usulan_pemulihan r JOIN tugas t ON t.id=r.tugas_id JOIN mata_kuliah m ON m.id=t.mk_id WHERE r.mahasiswa_id=? AND m.mahasiswa_id=? ORDER BY r.dibuat_epoch DESC,r.id DESC LIMIT 20",$uid,$uid);
  echo '<section class="innovation-card" id=recovery><div class=innovation-heading><div><span class=innovation-kicker>Recovery Planner · usulan, bukan tindakan otomatis</span><h2>Mulai ulang dengan langkah kecil</h2><p>Buat usulan untuk satu tugas, atau sebarkan sampai tujuh tugas terlambat dengan jarak dua hari. Deadline asli baru berubah setelah tiap usulan ditinjau dan dikonfirmasi.</p></div></div>';
  if(!$overdue) echo '<p class=kosong>Tidak ada tugas pribadi yang terlambat. Belum perlu membuat rencana pemulihan.</p>';
  else {
    if(count($overdue)>=2) echo '<p class=alarm-hint>Rencana kelompok memilih hingga tujuh deadline terlama. Setiap usulan dapat kamu terapkan atau tolak sendiri.</p>'.form('buat_rencana_pemulihan','','Usulkan rencana untuk beberapa tugas');
    $taskOptions='';
    foreach($overdue as $task) $taskOptions.='<option value='.(int)$task['id'].'>'.e($task['judul'].' · '.$task['nama'].' · terlambat sejak '.date('d-m-Y H:i',(int)$task['deadline_epoch']));
    echo form('buat_usulan_pemulihan','<label>Tugas terlambat<select name=tugas_id required>'.$taskOptions.'</select></label>','Buat usulan');
  }
  if($proposals) {
    echo '<div class=proposal-list>';
    foreach($proposals as $proposal) {
      $statusText=['diusulkan'=>'Menunggu konfirmasi','diterapkan'=>'Diterapkan','ditolak'=>'Ditolak'][$proposal['status']]??'Status tidak diketahui';
      echo '<article><div><strong>'.e($proposal['judul']).' · '.e($proposal['nama']).'</strong><small>'.e($statusText).' · deadline saat ini '.e(date('d-m-Y H:i',(int)$proposal['deadline_epoch'])).'</small></div><p>Usulan: '.e(date('d-m-Y H:i',(int)$proposal['deadline_usulan'])).' (dibuat dari deadline '.e(date('d-m-Y H:i',(int)$proposal['deadline_awal'])).').</p>';
      if($proposal['status']==='diusulkan') {
        $apply=form('terapkan_usulan_pemulihan','<input type=hidden name=id value='.(int)$proposal['id'].'>','Konfirmasi dan terapkan','aksi recovery-apply');
        $apply=str_replace('<form method=post ','<form data-confirm="Terapkan deadline usulan ini? Deadline tugas asli akan diperbarui." method=post ',$apply);
        echo $apply.form('tolak_usulan_pemulihan','<input type=hidden name=id value='.(int)$proposal['id'].'>','Tolak usulan','aksi');
      }
      echo '</article>';
    }
    echo '</div>';
  } else echo '<p class=kosong>Belum ada usulan pemulihan tersimpan.</p>';
  echo '</section>';
}

function innovationStyles(): string {
  return '<style>
    .innovation-nav{display:flex;gap:8px;overflow-x:auto;padding:8px 0 14px;scrollbar-width:thin}
    .innovation-nav a{flex:none;padding:8px 12px;border:1px solid var(--line);border-radius:999px;background:var(--card);text-decoration:none;font-size:.82rem}
    .innovation-card{margin:16px 0;padding:18px;border:1px solid var(--line);border-radius:20px;background:var(--card);box-shadow:var(--shadow-subtle);scroll-margin-top:16px}
    .innovation-card h2{margin:5px 0 7px;font-size:1.28rem}
    .innovation-card p{color:var(--muted)}
    .innovation-kicker{color:var(--green);font-size:.76rem;font-weight:750;letter-spacing:.08em;text-transform:uppercase}
    .innovation-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
    .innovation-heading p{margin:5px 0 10px}
    .weather-card{display:flex;align-items:center;justify-content:space-between;gap:16px;background:linear-gradient(125deg,var(--card),var(--tint))}
    .weather-score{display:grid;min-width:100px;min-height:100px;place-content:center;border:1px solid var(--line);border-radius:50%;color:var(--blue);font-size:2rem;font-weight:800;text-align:center}
    .weather-score small{display:block;color:var(--muted);font-size:.7rem;font-weight:500}
    .radar-grid,.capsule-grid,.knowledge-list,.proposal-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr));gap:10px;margin-top:12px}
    .radar-day,.capsule-item,.knowledge-list article,.proposal-list article{min-width:0;padding:13px;border:1px solid var(--line);border-radius:14px;background:var(--tint)}
    .radar-day>strong,.radar-day>small,.capsule-item>div strong,.capsule-item>div small,.knowledge-list article>div strong,.knowledge-list article>div small,.proposal-list article>div strong,.proposal-list article>div small{display:block}
    .radar-day>small,.radar-item small,.capsule-item small,.knowledge-list small,.proposal-list small{color:var(--muted);font-size:.78rem}
    .radar-item{display:grid;grid-template-columns:auto 1fr;gap:2px 8px;margin-top:10px;padding-top:8px;border-top:1px solid var(--line)}
    .radar-item time{font-weight:750;font-size:.82rem}.radar-item small{grid-column:2}
    .decision-list{display:grid;gap:8px;padding-left:28px}
    .decision-list li{padding:10px;border-bottom:1px solid var(--line)}
    .decision-list li>div{display:flex;justify-content:space-between;gap:10px}
    .decision-list li>div small,.decision-list li>small{display:block;color:var(--muted)}
    .decision-list li>small{margin-top:5px}
    .capsule-item p,.knowledge-list article p,.proposal-list article p{white-space:normal;overflow-wrap:anywhere}
    .capsule-delete{margin-top:8px}
    .stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:10px;margin:14px 0}
    .stat-grid article{display:grid;gap:5px;padding:13px;border:1px solid var(--line);border-radius:14px;background:var(--tint)}
    .stat-grid small,.stat-grid span{color:var(--muted)}.stat-grid strong{font-size:1.5rem;color:var(--blue)}
    .innovation-check{display:flex!important;align-items:center;gap:9px}
    .innovation-check input{width:auto!important}
    .recovery-apply{display:inline-block;margin:4px 8px 4px 0}
    @media(max-width:760px){.innovation-card{padding:14px;border-radius:17px}.weather-card{align-items:flex-start}.weather-score{min-width:76px;min-height:76px;font-size:1.6rem}.innovation-heading{flex-direction:column}.decision-list li>div{align-items:flex-start;flex-direction:column}}
  </style>';
}
