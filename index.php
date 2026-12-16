<?php
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict']);
session_start();
date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$c = require 'config.php';
require __DIR__.'/kalender.php';
try { $db = new mysqli($c['host'],$c['user'],$c['pass'],$c['db'],$c['port']); $db->set_charset('utf8mb4'); }
catch (Exception $ex) { exit('Koneksi database gagal. Nyalakan MySQL dan impor mysql_schema.sql, lalu cek config.php.'); }

const HARI = [1=>'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'];
const JT = "'TUGAS_DEKAT','TUGAS_KRITIS','TUGAS_LEWAT','TUGAS_H7','TUGAS_H3','TUGAS_H1'";
const PERTEMUAN = 16;
const IKON = ['hari'=>'M3 11l9-8 9 8v10h-6v-6H9v6H3z','mk'=>'M4 4h7v16H4zM13 4h7v16h-7z','jadwal'=>'M4 6h16v15H4zM4 10h16M8 3v5M16 3v5','tugas'=>'M4 12l5 5L20 6','kelompok'=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M20 8v6M23 11h-6','notifikasi'=>'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4','pengingat'=>'M4 4h16v16H4zM8 9h8M8 13h8M8 17h5','catatan'=>'M5 3h14v18H5zM9 8h6M9 12h6M9 16h3','laporan'=>'M5 20V11M12 20V4M19 20v-6','kalender'=>'M4 6h16v15H4zM4 10h16M8 3v5M16 3v5M8 15l3 3 5-5','fokus'=>'M12 8v4l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0','progres'=>'M5 20V11M12 20V4M19 20v-6','atur'=>'M4 7h16M4 17h16M9 4v6M15 14v6'];

function run($sql, ...$p) { global $db; $s=$db->prepare($sql); if($p) $s->bind_param(str_repeat('s',count($p)),...$p); $s->execute(); return $s->get_result(); }
function all($sql, ...$p) { return run($sql,...$p)->fetch_all(MYSQLI_ASSOC); }
function nextId($t) { return all("SELECT COALESCE(MAX(id),0)+1 n FROM `$t`")[0]['n']; }
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }
function need($ok,$msg) { if(!$ok) throw new InvalidArgumentException($msg); }
require __DIR__.'/innovations.php';
function parseWaktuLokal($nilai) {
  if(!is_string($nilai)) return false;
  $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$nilai,new DateTimeZone('Asia/Jakarta'));
  $error=DateTimeImmutable::getLastErrors();
  if(!$d || ($error && ($error['warning_count'] || $error['error_count'])) || $d->format('Y-m-d\TH:i')!==$nilai) return false;
  $tahun=(int)$d->format('Y');
  return $tahun>=2000 && $tahun<=2100 ? $d->getTimestamp() : false;
}
function milikMk($id,$uid) { return (bool)all("SELECT id FROM mata_kuliah WHERE id=? AND mahasiswa_id=?",$id,$uid); }
function milikJadwal($id,$uid) { return (bool)all("SELECT j.id FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id WHERE j.id=? AND m.mahasiswa_id=?",$id,$uid); }
function milikTugas($id,$uid) { return (bool)all("SELECT t.id FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE t.id=? AND m.mahasiswa_id=?",$id,$uid); }
function milikCatatan($id,$uid) { return (bool)all("SELECT c.id FROM catatan c JOIN mata_kuliah m ON m.id=c.mk_id WHERE c.id=? AND m.mahasiswa_id=?",$id,$uid); }
function milikAgenda($id,$uid) { return (bool)all("SELECT id FROM agenda WHERE id=? AND mahasiswa_id=?",$id,$uid); }
function pemilikKelompok($id,$uid) { return (bool)all("SELECT id FROM kelompok_belajar WHERE id=? AND pemilik_id=?",$id,$uid); }

$_SESSION['t'] ??= bin2hex(random_bytes(16));

// ---------------- Akun dan autentikasi
run("CREATE TABLE IF NOT EXISTS akun_login (mahasiswa_id INT PRIMARY KEY, salt VARCHAR(32) NOT NULL, hash CHAR(64) NOT NULL, gagal INT NOT NULL DEFAULT 0, kunci_sampai BIGINT NOT NULL DEFAULT 0, FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE) ENGINE=InnoDB");
if (!all("SHOW COLUMNS FROM mahasiswa LIKE 'email'"))
  run("ALTER TABLE mahasiswa ADD email VARCHAR(254) NULL");
if (!all("SHOW COLUMNS FROM mahasiswa LIKE 'whatsapp'"))
  run("ALTER TABLE mahasiswa ADD whatsapp VARCHAR(16) NULL");
if ((all("SHOW COLUMNS FROM mahasiswa LIKE 'nim'")[0]['Null'] ?? 'YES')==='NO')
  run("ALTER TABLE mahasiswa MODIFY nim VARCHAR(40) NULL");
if (!all("SHOW INDEX FROM mahasiswa WHERE Key_name='uq_mahasiswa_email'"))
  run("ALTER TABLE mahasiswa ADD UNIQUE KEY uq_mahasiswa_email (email)");
if (!all("SHOW INDEX FROM mahasiswa WHERE Key_name='uq_mahasiswa_whatsapp'"))
  run("ALTER TABLE mahasiswa ADD UNIQUE KEY uq_mahasiswa_whatsapp (whatsapp)");
run("CREATE TABLE IF NOT EXISTS registration_otps (
  recipient_hash CHAR(64) PRIMARY KEY,channel ENUM('email','whatsapp') NOT NULL,
  otp_hash CHAR(64) NOT NULL,expires_at BIGINT NOT NULL,attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at BIGINT NOT NULL,INDEX idx_registration_otp_expiry (expires_at)
) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS registration_otp_throttle (
  scope_hash CHAR(64) PRIMARY KEY,last_sent_at BIGINT NOT NULL DEFAULT 0,
  window_started_at BIGINT NOT NULL DEFAULT 0,sends TINYINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS whatsapp_test_throttle (
  scope_hash CHAR(64) PRIMARY KEY,last_sent_at BIGINT NOT NULL DEFAULT 0,
  window_started_at BIGINT NOT NULL DEFAULT 0,sends TINYINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB");
if (!all("SHOW COLUMNS FROM mahasiswa LIKE 'role'"))
  run("ALTER TABLE mahasiswa ADD role ENUM('user','admin') NOT NULL DEFAULT 'user'");
if (!all("SHOW COLUMNS FROM mahasiswa LIKE 'avatar_gender'"))
  run("ALTER TABLE mahasiswa ADD avatar_gender ENUM('laki-laki','perempuan') NOT NULL DEFAULT 'laki-laki'");
if (!all("SHOW COLUMNS FROM mahasiswa LIKE 'foto_profil'"))
  run("ALTER TABLE mahasiswa ADD foto_profil VARCHAR(80) NOT NULL DEFAULT ''");
if (!all("SHOW COLUMNS FROM mahasiswa LIKE 'kelas_krs'"))
  run("ALTER TABLE mahasiswa ADD kelas_krs ENUM('A','B','C','D') NOT NULL DEFAULT 'B'");
run("CREATE TABLE IF NOT EXISTS admin_bootstrap (id TINYINT PRIMARY KEY, mahasiswa_id INT NOT NULL UNIQUE) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS catatan (id INT AUTO_INCREMENT PRIMARY KEY, mk_id INT NOT NULL, isi TEXT NOT NULL, link VARCHAR(500) NOT NULL DEFAULT '', dibuat BIGINT NOT NULL, kategori VARCHAR(80) NOT NULL DEFAULT 'Umum', tanggal DATE NULL, FOREIGN KEY (mk_id) REFERENCES mata_kuliah(id) ON DELETE CASCADE) ENGINE=InnoDB");
if (!all("SHOW COLUMNS FROM catatan LIKE 'kategori'")) run("ALTER TABLE catatan ADD kategori VARCHAR(80) NOT NULL DEFAULT 'Umum'");
if (!all("SHOW COLUMNS FROM catatan LIKE 'tanggal'")) run("ALTER TABLE catatan ADD tanggal DATE NULL");
run("UPDATE catatan SET tanggal=DATE(FROM_UNIXTIME(dibuat)) WHERE tanggal IS NULL");
if (!all("SHOW COLUMNS FROM mata_kuliah LIKE 'nilai_terkini'")) run("ALTER TABLE mata_kuliah ADD nilai_terkini DECIMAL(5,2) NULL");
if (!all("SHOW COLUMNS FROM mata_kuliah LIKE 'target_nilai'")) run("ALTER TABLE mata_kuliah ADD target_nilai DECIMAL(5,2) NULL");
run("CREATE TABLE IF NOT EXISTS agenda (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, mahasiswa_id INT NOT NULL, mk_id INT NULL, judul VARCHAR(220) NOT NULL, jenis ENUM('agenda','ujian') NOT NULL DEFAULT 'agenda', mulai_epoch BIGINT NOT NULL, selesai_epoch BIGINT NOT NULL, lokasi VARCHAR(180) NOT NULL DEFAULT '', detail TEXT NOT NULL, INDEX idx_agenda_mulai (mahasiswa_id,mulai_epoch), FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE, FOREIGN KEY (mk_id) REFERENCES mata_kuliah(id) ON DELETE SET NULL) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS sesi_fokus (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, mahasiswa_id INT NOT NULL, mulai_epoch BIGINT NOT NULL, durasi_detik INT NOT NULL, status ENUM('selesai','dihentikan') NOT NULL DEFAULT 'selesai', UNIQUE KEY uq_sesi_fokus_mulai (mahasiswa_id,mulai_epoch), FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS kelompok_belajar (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,pemilik_id INT NOT NULL,nama VARCHAR(100) NOT NULL,dibuat_epoch BIGINT NOT NULL,
  INDEX idx_kelompok_pemilik (pemilik_id,nama),
  FOREIGN KEY (pemilik_id) REFERENCES mahasiswa(id) ON DELETE CASCADE
) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS anggota_kelompok (
  kelompok_id INT NOT NULL,mahasiswa_id INT NOT NULL,peran ENUM('pemilik','anggota') NOT NULL DEFAULT 'anggota',
  PRIMARY KEY (kelompok_id,mahasiswa_id),INDEX idx_anggota_mahasiswa (mahasiswa_id,kelompok_id),
  FOREIGN KEY (kelompok_id) REFERENCES kelompok_belajar(id) ON DELETE CASCADE,
  FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE
) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS tugas_kelompok (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,kelompok_id INT NOT NULL,dibuat_oleh INT NOT NULL,ditugaskan_ke INT NOT NULL,
  judul VARCHAR(180) NOT NULL,deskripsi TEXT NOT NULL,deadline_epoch BIGINT NOT NULL,
  status ENUM('belum','selesai') NOT NULL DEFAULT 'belum',dibuat_epoch BIGINT NOT NULL,selesai_epoch BIGINT NULL,
  INDEX idx_tugas_kelompok_deadline (kelompok_id,status,deadline_epoch),
  INDEX idx_tugas_kelompok_anggota (ditugaskan_ke,status,deadline_epoch),
  FOREIGN KEY (kelompok_id) REFERENCES kelompok_belajar(id) ON DELETE CASCADE,
  FOREIGN KEY (dibuat_oleh) REFERENCES mahasiswa(id) ON DELETE CASCADE,
  FOREIGN KEY (ditugaskan_ke) REFERENCES mahasiswa(id) ON DELETE CASCADE
) ENGINE=InnoDB");
run("CREATE TABLE IF NOT EXISTS riwayat_notifikasi (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,mahasiswa_id INT NOT NULL,kunci VARCHAR(190) NOT NULL,
  kategori VARCHAR(24) NOT NULL,pesan TEXT NOT NULL,dibuat_epoch BIGINT NOT NULL,dibaca_epoch BIGINT NULL,
  UNIQUE KEY uq_notif_user_kunci (mahasiswa_id,kunci),INDEX idx_notif_user_waktu (mahasiswa_id,dibuat_epoch),
  FOREIGN KEY (mahasiswa_id) REFERENCES mahasiswa(id) ON DELETE CASCADE
) ENGINE=InnoDB");
if (!all("SHOW COLUMNS FROM jadwal_kuliah LIKE 'krs_kelas'"))
  run("ALTER TABLE jadwal_kuliah ADD krs_kelas ENUM('A','B','C','D') NULL");
function hashSandi($salt,$pw) { $h=''; for($i=0;$i<50000;$i++) $h=hash('sha256',$h.$salt.$pw); return $h; }
function simpanSandi($uid,$pw,$ulang) {
  need(preg_match('/^[\x20-\x7e]{8,64}$/D',$pw), 'Kata sandi harus 8-64 karakter (huruf, angka, simbol biasa).');
  need($pw===$ulang, 'Ulangan kata sandi tidak sama.');
  $salt=bin2hex(random_bytes(16)); $h=hashSandi($salt,$pw);
  run("INSERT INTO akun_login(mahasiswa_id,salt,hash,gagal,kunci_sampai) VALUES(?,?,?,0,0) ON DUPLICATE KEY UPDATE salt=VALUES(salt),hash=VALUES(hash),gagal=0,kunci_sampai=0",$uid,$salt,$h);
  return $h;
}
function cekSandi($uid,$akun,$pw) {
  need($akun['kunci_sampai']<=time(), 'Terlalu banyak percobaan. Tunggu 1 menit.');
  if(hash_equals($akun['hash'],hashSandi($akun['salt'],$pw))) { run("UPDATE akun_login SET gagal=0,kunci_sampai=0 WHERE mahasiswa_id=?",$uid); return; }
  run("UPDATE akun_login SET gagal=gagal+1 WHERE mahasiswa_id=?",$uid);
  run("UPDATE akun_login SET kunci_sampai=?,gagal=0 WHERE mahasiswa_id=? AND gagal>=5",time()+60,$uid);
  need(false,'Kata sandi salah.');
}
function otpPepper() {
  global $c;
  $environment=getenv('OTP_PEPPER');
  $pepper=$environment!==false && $environment!=='' ? $environment : ($c['otp_pepper'] ?? '');
  $pepper=is_string($pepper)?$pepper:'';
  if(strlen($pepper)<32) throw new RuntimeException('Verifikasi OTP belum dikonfigurasi.');
  return $pepper;
}
function otpSetting($env,$key) {
  global $c;
  $value=getenv($env);
  return $value!==false && $value!=='' ? (string)$value : (string)($c[$key] ?? '');
}
function otpRecipient($channel,$value) {
  $value=trim((string)$value);
  if($channel==='email') {
    if(strlen($value)>254 || !filter_var($value,FILTER_VALIDATE_EMAIL))
      throw new InvalidArgumentException('Masukkan alamat email yang valid.');
    return strtolower($value);
  }
  if($channel==='whatsapp') {
    $number=preg_replace('/[\s().-]/','',$value);
    if(!is_string($number) || !preg_match('/\A\+[1-9][0-9]{7,14}\z/D',$number))
      throw new InvalidArgumentException('Gunakan nomor WhatsApp format internasional, misalnya +6281234567890.');
    return $number;
  }
  throw new InvalidArgumentException('Pilih metode OTP yang valid.');
}
function mahasiswaByIdentifier($identifier) {
  $identifier=trim((string)$identifier);
  if($identifier==='' || strlen($identifier)>254) return null;
  $account=all("SELECT id FROM mahasiswa WHERE nim=? LIMIT 1",$identifier)[0] ?? null;
  if($account) return $account;
  if(filter_var($identifier,FILTER_VALIDATE_EMAIL)) {
    $account=all("SELECT id FROM mahasiswa WHERE email=? LIMIT 1",strtolower($identifier))[0] ?? null;
    if($account) return $account;
  }
  $phone=preg_replace('/[\s().-]/','',$identifier);
  if(is_string($phone) && preg_match('/\A\+[1-9][0-9]{7,14}\z/D',$phone))
    return all("SELECT id FROM mahasiswa WHERE whatsapp=? LIMIT 1",$phone)[0] ?? null;
  return null;
}
function loginAccountByIdentifier($identifier) {
  $account=mahasiswaByIdentifier($identifier);
  return $account
    ? (all("SELECT m.*,a.salt,a.hash,a.gagal,a.kunci_sampai FROM mahasiswa m JOIN akun_login a ON a.mahasiswa_id=m.id WHERE m.id=?",$account['id'])[0] ?? null)
    : null;
}
function accountIdentifierLabel($account) {
  if(!empty($account['nim'])) return (string)$account['nim'];
  return (string)($account['email'] ?: ($account['whatsapp'] ?: 'Tanpa NIM'));
}
function otpRecipientHash($channel,$recipient,$pepper) {
  return hash_hmac('sha256','recipient|'.$channel.'|'.$recipient,$pepper);
}
function smtpRead($socket) {
  $response='';
  do {
    $line=fgets($socket,515);
    if($line===false) throw new RuntimeException('SMTP unavailable');
    $response=$line;
  } while(isset($line[3]) && $line[3]==='-');
  return (int)substr($response,0,3);
}
function smtpCommand($socket,$command,$expected) {
  if(fwrite($socket,$command."\r\n")===false || smtpRead($socket)!==$expected)
    throw new RuntimeException('SMTP unavailable');
}
function sendRegistrationOtpEmail($email,$code) {
  $host=otpSetting('SMTP_HOST','smtp_host');
  $from=otpSetting('SMTP_FROM','smtp_from');
  $port=(int)(otpSetting('SMTP_PORT','smtp_port') ?: 587);
  $encryption=strtolower(otpSetting('SMTP_ENCRYPTION','smtp_encryption') ?: 'tls');
  $username=otpSetting('SMTP_USER','smtp_user');
  $password=otpSetting('SMTP_PASS','smtp_pass');
  $fromName=otpSetting('SMTP_FROM_NAME','smtp_from_name') ?: 'Taskora';
  if($host==='' || $from==='' || !filter_var($from,FILTER_VALIDATE_EMAIL) ||
     !filter_var($email,FILTER_VALIDATE_EMAIL) || $port<1 || $port>65535 ||
     !in_array($encryption,['tls','ssl','none'],true) ||
     (($username==='')!==($password===''))) return false;
  $socket=null;
  try {
    $target=($encryption==='ssl'?'ssl://':'').$host.':'.$port;
    $socket=@stream_socket_client($target,$errno,$error,8,STREAM_CLIENT_CONNECT);
    if(!$socket) return false;
    stream_set_timeout($socket,8);
    if(smtpRead($socket)!==220) throw new RuntimeException('SMTP unavailable');
    smtpCommand($socket,'EHLO taskora.local',250);
    if($encryption==='tls') {
      smtpCommand($socket,'STARTTLS',220);
      if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))
        throw new RuntimeException('SMTP unavailable');
      smtpCommand($socket,'EHLO taskora.local',250);
    }
    if($username!=='') {
      smtpCommand($socket,'AUTH LOGIN',334);
      smtpCommand($socket,base64_encode($username),334);
      smtpCommand($socket,base64_encode($password),235);
    }
    smtpCommand($socket,'MAIL FROM:<'.$from.'>',250);
    smtpCommand($socket,'RCPT TO:<'.$email.'>',250);
    smtpCommand($socket,'DATA',354);
    $safeName=str_replace(["\r","\n",'"'],'',$fromName);
    $body="Kode OTP Taskora Anda: ".$code."\r\nBerlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun.";
    $message='From: "'.$safeName.'" <'.$from.">\r\nTo: <".$email.">\r\nSubject: Kode OTP Taskora\r\n".
      "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n".$body;
    $message=preg_replace('/(?m)^\./','..',$message);
    if(fwrite($socket,rtrim($message,"\r\n")."\r\n.\r\n")===false || smtpRead($socket)!==250)
      throw new RuntimeException('SMTP unavailable');
    @fwrite($socket,"QUIT\r\n");
    return true;
  } catch (RuntimeException $ex) {
    return false;
  } finally {
    if(is_resource($socket)) fclose($socket);
  }
}
function sendFonnteWhatsapp($phone,$message) {
  $token=otpSetting('FONNTE_TOKEN','fonnte_token');
  if($token==='') return false;
  $fields=http_build_query([
    'target'=>ltrim($phone,'+'),
    'message'=>$message
  ]);
  if(function_exists('curl_init')) {
    $curl=curl_init('https://api.fonnte.com/send');
    if($curl===false) return false;
    curl_setopt_array($curl,[
      CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$fields,
      CURLOPT_HTTPHEADER=>['Authorization: '.$token,'Content-Type: application/x-www-form-urlencoded'],
      CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,
      CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2
    ]);
    $body=curl_exec($curl); $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    curl_close($curl);
  } else {
    $context=stream_context_create([
      'http'=>['method'=>'POST','header'=>"Authorization: ".$token."\r\nContent-Type: application/x-www-form-urlencoded\r\n",
        'content'=>$fields,'timeout'=>10,'ignore_errors'=>true],
      'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]
    ]);
    $body=@file_get_contents('https://api.fonnte.com/send',false,$context);
    $status=0;
    foreach($http_response_header ?? [] as $header)
      if(preg_match('/\AHTTP\/\S+\s+([0-9]{3})/',$header,$match)) $status=(int)$match[1];
  }
  if(!is_string($body) || $status<200 || $status>=300) return false;
  $result=json_decode($body,true);
  return is_array($result) && ($result['status'] ?? false)===true;
}
function sendRegistrationOtpWhatsapp($phone,$code) {
  return sendFonnteWhatsapp($phone,'Kode OTP Taskora Anda: '.$code.'. Berlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun.');
}
function reserveWhatsappTest($uid,$phone,$ip,$pepper) {
  global $db;
  $scopeLimits=[
    hash_hmac('sha256','recipient|'.$phone,$pepper)=>3,
    hash_hmac('sha256','account|'.(int)$uid,$pepper)=>5,
    hash_hmac('sha256','ip|'.(string)$ip,$pepper)=>10
  ];
  $scopeHashes=array_keys($scopeLimits);
  sort($scopeHashes,SORT_STRING);
  $now=time();
  $db->begin_transaction();
  try {
    run("DELETE FROM whatsapp_test_throttle WHERE last_sent_at<?",$now-86400);
    foreach($scopeHashes as $scope)
      run("INSERT IGNORE INTO whatsapp_test_throttle(scope_hash) VALUES(?)",$scope);
    $rows=all("SELECT scope_hash,last_sent_at,window_started_at,sends FROM whatsapp_test_throttle WHERE scope_hash IN (?,?,?) ORDER BY scope_hash FOR UPDATE",...$scopeHashes);
    $limits=[];
    foreach($rows as $row) $limits[$row['scope_hash']]=$row;
    foreach($scopeHashes as $scope) {
      $row=$limits[$scope] ?? ['last_sent_at'=>0,'window_started_at'=>0,'sends'=>0];
      if($now-(int)$row['last_sent_at']<60)
        throw new InvalidArgumentException('Tunggu sebentar sebelum mengirim pesan uji lagi.');
      $count=(int)$row['window_started_at']<=$now-3600?0:(int)$row['sends'];
      if($count >= $scopeLimits[$scope])
        throw new InvalidArgumentException('Batas pesan uji tercapai. Coba lagi nanti.');
      $started=$count===0?$now:(int)$row['window_started_at'];
      run("UPDATE whatsapp_test_throttle SET last_sent_at=?,window_started_at=?,sends=? WHERE scope_hash=?",
        $now,$started,$count+1,$scope);
    }
    $db->commit();
  } catch (InvalidArgumentException $ex) {
    $db->rollback();
    throw $ex;
  } catch (Throwable $ex) {
    $db->rollback();
    throw new RuntimeException('WhatsApp test unavailable.');
  }
}
function sendReminderWhatsappTest($uid,$phoneInput,$message,$ip) {
  if(otpSetting('FONNTE_TOKEN','fonnte_token')==='') throw new RuntimeException('Fonnte is not configured.');
  $pepper=otpPepper();
  $phone=otpRecipient('whatsapp',$phoneInput);
  $message=trim((string)$message);
  if($message==='' || strlen($message)>2000)
    throw new InvalidArgumentException('Isi pesan uji wajib diisi dan maksimal 2.000 byte.');
  reserveWhatsappTest($uid,$phone,$ip,$pepper);
  $body="SIMULASI PESAN TASKORA\n\n".$message."\n\nIni pesan uji. Tidak ada tindakan yang perlu dibalas.";
  return sendFonnteWhatsapp($phone,$body);
}
function requestRegistrationOtp($channel,$input,$ip) {
  global $db;
  $pepper=otpPepper();
  $recipient=otpRecipient($channel,$input);
  $recipientHash=otpRecipientHash($channel,$recipient,$pepper);
  $ipHash=hash_hmac('sha256','ip|'.(string)$ip,$pepper);
  $scopeLimits=[
    hash_hmac('sha256','recipient|'.$recipientHash,$pepper)=>3,
    hash_hmac('sha256','ip|'.$ipHash,$pepper)=>10
  ];
  $scopeHashes=array_keys($scopeLimits);
  sort($scopeHashes,SORT_STRING);
  $now=time();
  $db->begin_transaction();
  try {
    run("DELETE FROM registration_otp_throttle WHERE last_sent_at<?",$now-86400);
    run("DELETE FROM registration_otps WHERE expires_at<?",$now);
    foreach($scopeHashes as $scope)
      run("INSERT IGNORE INTO registration_otp_throttle(scope_hash) VALUES(?)",$scope);
    $rows=all("SELECT scope_hash,last_sent_at,window_started_at,sends FROM registration_otp_throttle WHERE scope_hash IN (?,?) ORDER BY scope_hash FOR UPDATE",$scopeHashes[0],$scopeHashes[1]);
    $limits=[];
    foreach($rows as $row) $limits[$row['scope_hash']]=$row;
    foreach($scopeHashes as $scope) {
      $row=$limits[$scope] ?? ['last_sent_at'=>0,'window_started_at'=>0,'sends'=>0];
      if($now-(int)$row['last_sent_at']<60)
        throw new InvalidArgumentException('Tunggu sebentar sebelum meminta kode baru.');
      $limit=(int)$row['window_started_at']<=$now-3600 ? 0 : (int)$row['sends'];
      $maximum=$scopeLimits[$scope];
      if($limit >= $maximum)
        throw new InvalidArgumentException('Batas permintaan OTP tercapai. Coba lagi nanti.');
      $started=$limit===0 ? $now : (int)$row['window_started_at'];
      run("UPDATE registration_otp_throttle SET last_sent_at=?,window_started_at=?,sends=? WHERE scope_hash=?",
        $now,$started,$limit+1,$scope);
    }
    $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
    $codeHash=hash_hmac('sha256',$recipientHash.'|'.$code,$pepper);
    run("INSERT INTO registration_otps(recipient_hash,channel,otp_hash,expires_at,attempts,created_at)
      VALUES(?,?,?,?,0,?) ON DUPLICATE KEY UPDATE channel=VALUES(channel),otp_hash=VALUES(otp_hash),
      expires_at=VALUES(expires_at),attempts=0,created_at=VALUES(created_at)",
      $recipientHash,$channel,$codeHash,$now+600,$now);
    $db->commit();
  } catch (InvalidArgumentException $ex) {
    $db->rollback();
    throw $ex;
  } catch (Throwable $ex) {
    $db->rollback();
    throw new RuntimeException('OTP request unavailable.');
  }
  $sent=$channel==='email'
    ? sendRegistrationOtpEmail($recipient,$code)
    : sendRegistrationOtpWhatsapp($recipient,$code);
  if(!$sent) {
    run("DELETE FROM registration_otps WHERE recipient_hash=? AND otp_hash=?",$recipientHash,$codeHash);
    return false;
  }
  return true;
}
function verifyRegistrationOtp($channel,$recipient,$code,$pepper) {
  global $db;
  $recipientHash=otpRecipientHash($channel,$recipient,$pepper);
  $row=all("SELECT channel,otp_hash,expires_at,attempts FROM registration_otps WHERE recipient_hash=? FOR UPDATE",$recipientHash)[0] ?? null;
  if(!$row || $row['channel']!==$channel || (int)$row['expires_at']<=time() || (int)$row['attempts']>=5)
    return false;
  $code=(string)$code;
  $provided=hash_hmac('sha256',$recipientHash.'|'.$code,$pepper);
  if(!preg_match('/\A[0-9]{6}\z/D',$code) || !hash_equals($row['otp_hash'],$provided)) {
    $attempts=(int)$row['attempts']+1;
    if($attempts>=5) run("DELETE FROM registration_otps WHERE recipient_hash=?",$recipientHash);
    else run("UPDATE registration_otps SET attempts=? WHERE recipient_hash=?",$attempts,$recipientHash);
    return false;
  }
  run("DELETE FROM registration_otps WHERE recipient_hash=?",$recipientHash);
  return true;
}
$adminKey=$c['admin_setup_key'] ?? getenv('ADMIN_SETUP_KEY');
$adminKey=is_string($adminKey)?$adminKey:'';
$page = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'hari';
$aksi = is_string($_POST['aksi'] ?? null) ? $_POST['aksi'] : '';
$me=null; $uid=0; $akun=null; $login=false;
if (isset($_SESSION['user_id'],$_SESSION['login'])) {
  $saatIni=all("SELECT m.*,a.salt,a.hash,a.gagal,a.kunci_sampai FROM mahasiswa m JOIN akun_login a ON a.mahasiswa_id=m.id WHERE m.id=?",$_SESSION['user_id'])[0] ?? null;
  if($saatIni && hash_equals($saatIni['hash'],(string)$_SESSION['login'])) {
    $me=$saatIni; $uid=(int)$me['id']; $akun=$saatIni; $login=true;
  } else { unset($_SESSION['user_id'],$_SESSION['login']); }
}
if(isset($_GET['avatar'])) {
  $photo=is_string($_GET['avatar'])?$_GET['avatar']:'';
  if(!$login || !preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/i',$photo) ||
     !all("SELECT id FROM mahasiswa WHERE id=? AND foto_profil=?",$uid,$photo)) {
    http_response_code(404); exit;
  }
  $ext=strtolower(pathinfo($photo,PATHINFO_EXTENSION));
  $mime=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$ext];
  $path=__DIR__.'/uploads/avatars/'.$photo;
  if(!is_file($path)) { http_response_code(404); exit; }
  header('Content-Type: '.$mime);
  header('Content-Length: '.filesize($path));
  header('X-Content-Type-Options: nosniff');
  header('Cache-Control: private, no-store');
  readfile($path);
  exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && $aksi==='daftar') {
  try {
    $token=$_POST['t'] ?? '';
    need(is_string($token) && hash_equals($_SESSION['t'],$token), 'Sesi kedaluwarsa, muat ulang halaman.');
    $field=static fn($name,$default='')=>is_string($_POST[$name] ?? null)?$_POST[$name]:$default;
    $nim=trim($field('nim')); $nama=trim($field('nama'));
    need(strlen($nim)<=40 && $nama!=='' && strlen($nama)<=150, 'NIM terlalu panjang atau nama tidak valid.');
    $gender=$field('avatar_gender','laki-laki');
    need(in_array($gender,['laki-laki','perempuan'],true), 'Pilihan avatar tidak valid.');
    $channel=$field('otp_channel');
    $recipient=otpRecipient($channel,$field('otp_recipient'));
    $pepper=otpPepper();
    $pw=$field('sandi'); $ulang=$field('ulang');
    need(preg_match('/^[\x20-\x7e]{8,64}$/D',$pw), 'Kata sandi harus 8-64 karakter (huruf, angka, simbol biasa).');
    need($pw===$ulang, 'Ulangan kata sandi tidak sama.');
    $preferences=[];
    foreach(['menit_kuliah'=>[30,5,180],'jam_tugas'=>[24,1,168],'jam_kritis'=>[3,1,48],'ambang_alpa'=>[3,1,10]] as $name=>[$default,$minimum,$maximum]) {
      $value=filter_var($_POST[$name] ?? $default,FILTER_VALIDATE_INT);
      need($value!==false && $value>=$minimum && $value<=$maximum, 'Pengaturan pengingat tidak valid.');
      $preferences[$name]=(int)$value;
    }
    $role='user';
    $kodeAdmin=$field('kode_admin');
    if($kodeAdmin!=='') {
      need($adminKey!=='' && hash_equals($adminKey,$kodeAdmin), 'Kode admin tidak valid.');
      need(!all("SELECT id FROM mahasiswa WHERE role='admin' LIMIT 1") && !all("SELECT id FROM admin_bootstrap WHERE id=1"), 'Admin awal sudah dibuat; hubungi admin untuk mendapatkan akses.');
      $role='admin';
    }
    $salt=bin2hex(random_bytes(16));
    $pending=[
      'nim'=>$nim,'nama'=>$nama,'gender'=>$gender,'channel'=>$channel,'recipient'=>$recipient,
      'salt'=>$salt,'hash'=>hashSandi($salt,$pw),'preferences'=>$preferences,
      'reminders_active'=>$field('pengingat_aktif')==='1'?1:0,'role'=>$role,'created_at'=>time()
    ];
    if(!requestRegistrationOtp($channel,$recipient,$_SERVER['REMOTE_ADDR'] ?? ''))
      throw new RuntimeException('OTP delivery unavailable.');
    $_SESSION['registration_pending']=$pending;
    $_SESSION['msg']='Kode verifikasi dikirim jika alamat tujuan dapat menerimanya. Masukkan kode di halaman verifikasi.';
    header('Location: ?auth=verifikasi'); exit;
  } catch (InvalidArgumentException $ex) {
    $_SESSION['msg']=$ex->getMessage();
  } catch (mysqli_sql_exception $ex) {
    $_SESSION['msg']='Pendaftaran belum dapat diproses. Coba lagi nanti.';
  } catch (RuntimeException $ex) {
    $_SESSION['msg']='Pengiriman OTP belum tersedia. Periksa konfigurasi layanan.';
  }
  header('Location: ?auth=daftar'); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && in_array($aksi,['verifikasi_pendaftaran','kirim_ulang_otp'],true)) {
  $pending=$_SESSION['registration_pending'] ?? null;
  $token=$_POST['t'] ?? '';
  if(!is_string($token) || !hash_equals($_SESSION['t'],$token)) {
    $_SESSION['msg']='Sesi kedaluwarsa, muat ulang halaman.';
    header('Location: ?auth=daftar'); exit;
  }
  if(!is_array($pending) || !isset($pending['created_at']) || time()-(int)$pending['created_at']>600) {
    unset($_SESSION['registration_pending']);
    $_SESSION['msg']='Sesi pendaftaran kedaluwarsa. Silakan daftar kembali.';
    header('Location: ?auth=daftar'); exit;
  }
  $transactionStarted=false;
  try {
    if($aksi==='kirim_ulang_otp') {
      if(!requestRegistrationOtp($pending['channel'],$pending['recipient'],$_SERVER['REMOTE_ADDR'] ?? ''))
        throw new RuntimeException('OTP delivery unavailable.');
      $pending['created_at']=time();
      $_SESSION['registration_pending']=$pending;
      $_SESSION['msg']='Jika tujuan dapat menerima pesan, kode verifikasi baru telah dikirim.';
      header('Location: ?auth=verifikasi'); exit;
    }
    $pepper=otpPepper();
    $db->begin_transaction();
    $transactionStarted=true;
    $uid=(int)nextId('mahasiswa');
    if(!verifyRegistrationOtp($pending['channel'],$pending['recipient'],
      is_string($_POST['otp'] ?? null)?$_POST['otp']:'',$pepper)) {
      $db->commit();
      $transactionStarted=false;
      need(false, 'Kode tidak valid atau kedaluwarsa. Periksa kode, lalu coba lagi atau kirim ulang.');
    }
    $recipient=$pending['recipient'];
    $nim=$pending['nim'];
    $duplicate=all("SELECT id FROM mahasiswa WHERE nim=? OR email=? OR whatsapp=? LIMIT 1",
      $recipient,$recipient,$recipient);
    if(!$duplicate && $nim!=='')
      $duplicate=all("SELECT id FROM mahasiswa WHERE nim=? OR email=? OR whatsapp=? LIMIT 1",$nim,$nim,$nim);
    if($duplicate) {
      $db->commit();
      $transactionStarted=false;
      unset($_SESSION['registration_pending']);
      $_SESSION['msg']='Data pendaftaran tidak dapat diproses. Periksa kembali data yang dimasukkan.';
      header('Location: ?auth=daftar'); exit;
    }
    $nimDb=$pending['nim']!==''?$pending['nim']:null;
    $email=$pending['channel']==='email'?$pending['recipient']:null;
    $whatsapp=$pending['channel']==='whatsapp'?$pending['recipient']:null;
    run("INSERT INTO mahasiswa(id,nim,nama,role,avatar_gender,email,whatsapp) VALUES(?,?,?,?,?,?,?)",
      $uid,$nimDb,$pending['nama'],$pending['role'],$pending['gender'],$email,$whatsapp);
    if($pending['role']==='admin') run("INSERT INTO admin_bootstrap(id,mahasiswa_id) VALUES(1,?)",$uid);
    $preferences=$pending['preferences'];
    run("INSERT INTO pengaturan(mahasiswa_id,menit_kuliah,jam_tugas,jam_kritis,ambang_alpa,aktif) VALUES(?,?,?,?,?,?)",
      $uid,$preferences['menit_kuliah'],$preferences['jam_tugas'],$preferences['jam_kritis'],
      $preferences['ambang_alpa'],$pending['reminders_active']);
    run("INSERT INTO akun_login(mahasiswa_id,salt,hash,gagal,kunci_sampai) VALUES(?,?,?,0,0)",
      $uid,$pending['salt'],$pending['hash']);
    $db->commit();
    $transactionStarted=false;
    unset($_SESSION['registration_pending']);
    session_regenerate_id(true);
    $_SESSION['msg']='Akun berhasil dibuat. Silakan masuk dengan email atau nomor telepon.';
    header('Location: ?auth=masuk'); exit;
  } catch (InvalidArgumentException $ex) {
    $_SESSION['msg']=$ex->getMessage();
  } catch (mysqli_sql_exception $ex) {
    if($transactionStarted) $db->rollback();
    $_SESSION['msg']='Data pendaftaran tidak dapat diproses. Periksa data atau mulai kembali.';
  } catch (RuntimeException $ex) {
    if($transactionStarted) $db->rollback();
    $_SESSION['msg']='Verifikasi OTP belum tersedia. Periksa konfigurasi layanan.';
  }
  header('Location: ?auth=verifikasi'); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && $aksi==='send_whatsapp_test') {
  if(!$login) { http_response_code(403); exit('Akses tidak diizinkan.'); }
  try {
    $token=$_POST['t'] ?? '';
    need(is_string($token) && hash_equals($_SESSION['t'],$token), 'Sesi kedaluwarsa, muat ulang halaman.');
    need(($_POST['consent'] ?? '')==='1', 'Konfirmasi izin mengirim pesan uji terlebih dahulu.');
    $sent=sendReminderWhatsappTest(
      $uid,
      is_string($_POST['wa_phone'] ?? null)?$_POST['wa_phone']:'',
      is_string($_POST['message'] ?? null)?$_POST['message']:'',
      $_SERVER['REMOTE_ADDR'] ?? ''
    );
    $_SESSION['msg']=$sent
      ?'API Fonnte menerima pesan uji. Pengiriman akhir bergantung pada layanan WhatsApp.'
      :'API Fonnte tidak menerima pesan uji. Periksa konfigurasi dan coba lagi nanti.';
  } catch (InvalidArgumentException $ex) {
    $_SESSION['msg']=$ex->getMessage();
  } catch (RuntimeException $ex) {
    $_SESSION['msg']='Pengiriman pesan uji gagal. Atur FONNTE_TOKEN dan OTP_PEPPER, lalu coba lagi.';
  } catch (mysqli_sql_exception $ex) {
    $_SESSION['msg']='Pengiriman pesan uji gagal. Coba lagi nanti.';
  }
  header('Location: ?p=pengingat'); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && in_array($aksi,['masuk','ganti_sandi','keluar','admin_role'],true)) {
  try {
    $token=$_POST['t'] ?? '';
    need(is_string($token) && hash_equals($_SESSION['t'],$token), 'Sesi kedaluwarsa, muat ulang halaman.');
    if($aksi==='masuk') {
      $identifier=trim((string)($_POST['identifier'] ?? $_POST['nim'] ?? '')); $pw=(string)($_POST['sandi'] ?? '');
      need($identifier!=='' && strlen($identifier)<=254 && $pw!=='' && strlen($pw)<=64, 'Email, nomor telepon/NIM, atau kata sandi salah.');
      $calon=loginAccountByIdentifier($identifier);
      need((bool)$calon, 'Email, nomor telepon/NIM, atau kata sandi salah.');
      cekSandi((int)$calon['id'],$calon,$pw);
      session_regenerate_id(true); $_SESSION['user_id']=(int)$calon['id']; $_SESSION['login']=$calon['hash'];
      header('Location: ?p=hari'); exit;
    } elseif($aksi==='ganti_sandi' && $login) {
      cekSandi($uid,$akun,(string)($_POST['lama'] ?? ''));
      $hash=simpanSandi($uid,(string)($_POST['sandi'] ?? ''),(string)($_POST['ulang'] ?? ''));
      $_SESSION['login']=$hash; $_SESSION['msg']='Kata sandi berhasil diganti.';
    } elseif($aksi==='keluar' && $login) {
      unset($_SESSION['login'],$_SESSION['user_id']); session_regenerate_id(true);
    } elseif($aksi==='admin_role' && $login && $me['role']==='admin') {
      $target=(int)($_POST['id'] ?? 0); $role=(string)($_POST['role'] ?? '');
      need(in_array($role,['user','admin'],true), 'Peran tidak valid.');
      need((bool)all("SELECT id FROM mahasiswa WHERE id=?",$target), 'Akun tidak ditemukan.');
      if($role==='user' && $target===$uid)
        need(count(all("SELECT id FROM mahasiswa WHERE role='admin'"))>1, 'Admin terakhir tidak dapat menghapus hak adminnya sendiri.');
      run("UPDATE mahasiswa SET role=? WHERE id=?",$role,$target);
      $_SESSION['msg']='Peran akun diperbarui.';
    }
  } catch (InvalidArgumentException $ex) { $_SESSION['msg']=$ex->getMessage(); }
    catch (mysqli_sql_exception $ex) { $db->rollback(); $_SESSION['msg']='Gagal memproses akun.'; }
    catch (RuntimeException $ex) { $_SESSION['msg']='Verifikasi OTP belum tersedia. Periksa konfigurasi layanan.'; }
  header('Location: '.($aksi==='masuk'?'?auth=masuk':'?p='.urlencode($page))); exit;
}
if(!$login) {
  header('Cache-Control: no-store, private');
  $auth=(string)($_GET['auth'] ?? 'masuk');
  $daftar=$auth==='daftar'; $verifikasi=$auth==='verifikasi';
  $pending=$_SESSION['registration_pending'] ?? null;
  if($verifikasi && (!is_array($pending) || !isset($pending['created_at']) || time()-(int)$pending['created_at']>600)) {
    unset($_SESSION['registration_pending']);
    $_SESSION['msg']='Sesi pendaftaran kedaluwarsa. Silakan daftar kembali.';
    header('Location: ?auth=daftar'); exit;
  }
  if(is_array($pending) && isset($pending['created_at']) && time()-(int)$pending['created_at']>600) {
    unset($_SESSION['registration_pending']);
    $pending=null;
  }
  $draft=is_array($pending)?$pending:[];
  $pesan=$_SESSION['msg'] ?? ''; unset($_SESSION['msg']); $pesanOk=(bool)preg_match('/berhasil|dikirim/i',(string)$pesan);
  $isi="<input type=hidden name=t value='{$_SESSION['t']}'><input type=hidden name=aksi value=".($daftar?'daftar':'masuk').">";
  if($daftar) {
    $channelDraft=($draft['channel'] ?? '')==='whatsapp'?'whatsapp':'email';
    $preferencesDraft=$draft['preferences'] ?? [];
    $activeDraft=array_key_exists('reminders_active',$draft)?(int)$draft['reminders_active']===1:true;
    $isi.='<label for=nim>NIM (opsional, untuk pencarian kelompok)<input id=nim name=nim maxlength=40 autocomplete=off placeholder="Boleh dikosongkan" value="'.e($draft['nim'] ?? '').'"></label>';
    $isi.='<label for=nama>Nama lengkap<input id=nama name=nama maxlength=150 required autocomplete=name placeholder="Nama sesuai identitas" value="'.e($draft['nama'] ?? '').'"></label>';
    $isi.='<label for=avatar_gender>Avatar default<select id=avatar_gender name=avatar_gender><option value=laki-laki'.(($draft['gender'] ?? '')==='perempuan'?'':' selected').'>Laki-laki</option><option value=perempuan'.(($draft['gender'] ?? '')==='perempuan'?' selected':'').'>Perempuan</option></select></label>';
    $isi.='<label for=otp_channel>Kirim kode verifikasi melalui<select id=otp_channel name=otp_channel><option value=email'.($channelDraft==='email'?' selected':'').'>Email</option><option value=whatsapp'.($channelDraft==='whatsapp'?' selected':'').'>WhatsApp</option></select></label>';
    $emailInput=$channelDraft==='email';
    $isi.='<label for=otp_recipient id=otp-recipient-label>'.($emailInput?'Alamat email':'Nomor WhatsApp (format internasional)').'<input id=otp_recipient name=otp_recipient type='.($emailInput?'email':'tel').' maxlength='.($emailInput?'254':'20').' required autocomplete='.($emailInput?'email':'tel').' placeholder="'.($emailInput?'nama@example.com':'+6281234567890').'" value="'.e($draft['recipient'] ?? '').'"></label>';
    $isi.='<fieldset class=auth-group><legend>Pengaturan pengingat awal</legend>';
    foreach(['menit_kuliah'=>['Menit sebelum kuliah',30,5,180],'jam_tugas'=>['Jam sebelum deadline tugas',24,1,168],'jam_kritis'=>['Jam untuk pengingat kritis',3,1,48],'ambang_alpa'=>['Ambang alpa',3,1,10]] as $name=>[$label,$default,$minimum,$maximum])
      $isi.='<label for='.$name.'>'.e($label).'<input id='.$name.' name='.$name.' type=number min='.$minimum.' max='.$maximum.' value='.e($preferencesDraft[$name] ?? $default).' required></label>';
    $isi.='<label for=pengingat_aktif>Pengingat aktif saat akun dibuat<input id=pengingat_aktif name=pengingat_aktif type=checkbox value=1'.($activeDraft?' checked':'').'></label></fieldset>';
  } else {
    $isi.="<label for=identifier>Email, nomor telepon, atau NIM<input id=identifier name=identifier maxlength=254 required autofocus autocomplete=username placeholder='email, +628..., atau NIM lama'></label>";
  }
  if(!$verifikasi) {
    $isi.="<label for=sandi>Kata sandi<div class=password-field><input id=sandi type=password name=sandi required ".($daftar?'minlength=8 maxlength=64 autocomplete=new-password':'autocomplete=current-password')." placeholder='Masukkan kata sandi'><button class=password-toggle type=button aria-label='Tampilkan kata sandi' aria-pressed=false><svg viewBox='0 0 24 24' aria-hidden=true><path d='M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z'/><circle cx=12 cy=12 r=2.5/></svg></button></div></label>";
    if($daftar) $isi.="<label for=ulang>Ulangi kata sandi<input id=ulang type=password name=ulang required autocomplete=new-password placeholder='Ketik ulang kata sandi'></label><details class=admin-setup><summary>Daftar sebagai admin</summary><label for=kode_admin>Kode setup admin<input id=kode_admin type=password name=kode_admin autocomplete=off placeholder='Gunakan kode dari config.php'></label><small>Hanya diperlukan untuk membuat admin pertama.</small></details>";
  }
  $maskedRecipient='';
  if($verifikasi) {
    $recipient=(string)$pending['recipient'];
    if($pending['channel']==='email' && strpos($recipient,'@')!==false) {
      [$local,$domain]=explode('@',$recipient,2);
      $maskedRecipient=substr($local,0,1).str_repeat('*',max(3,strlen($local)-1)).'@'.$domain;
    } else {
      $maskedRecipient=substr($recipient,0,3).str_repeat('*',max(3,strlen($recipient)-5)).substr($recipient,-2);
    }
  }
  ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#07110f">
  <title><?= $verifikasi ? 'Verifikasi akun' : ($daftar ? 'Daftar' : 'Masuk') ?> · Taskora</title>
  <link rel="icon" type="image/png" href="taskora-mark.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{color-scheme:dark;--forest:#163f32;--forest-deep:#102f28;--green:#a4e1b4;--mint:#dff0df;--gold:#e4b85e;--paper:#07110f;--ink:#f3f5ef;--muted:#bac5be;--line:#ffffff26;--white:#0b1413}
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;padding:24px;background:linear-gradient(112deg,#06100d66,#08121a80 54%,#07110f66),url("pengingat-background.jpeg") center 52%/cover fixed no-repeat,var(--paper);color:var(--ink);font:15px/1.55 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
    @keyframes uin-watermark-rotate{from{transform:rotate(0)}to{transform:rotate(360deg)}}
    .auth-topbar{position:relative;z-index:1;width:min(1060px,100%);display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 auto 14px;padding:8px 10px 8px 15px;border:1px solid #ffffff2b;border-radius:15px;background:#081411b8;box-shadow:0 12px 30px #0003;backdrop-filter:blur(18px) saturate(115%)}
    .auth-topbar-brand{display:flex;align-items:center;gap:10px;color:#f3f5ef;text-decoration:none;font-weight:800;letter-spacing:-.03em}
    .auth-topbar-brand img{width:32px;height:32px;object-fit:contain}
    .auth-topbar-brand span{color:#49d5a6}
    .auth-topbar nav{display:flex;align-items:center;gap:6px}
    .auth-topbar nav a{padding:9px 13px;border:1px solid transparent;border-radius:999px;color:#d4e4d7;font-size:.84rem;font-weight:700;text-decoration:none;transition:background .18s,border-color .18s,color .18s}
    .auth-topbar nav a:hover,.auth-topbar nav a[aria-current=page]{border-color:#ffffff30;background:#ffffff12;color:#fff}
    .auth-topbar nav a.auth-nav-cta{border-color:#e8c87975;background:#e8c879;color:#14251c}
    .auth-topbar nav a.auth-nav-cta:hover{background:#f0d591}
    .auth-layout{position:relative;z-index:1;width:min(1060px,100%);min-height:650px;margin:0 auto;display:grid;grid-template-columns:1fr .9fr;overflow:hidden;border:1px solid #ffffff35;border-radius:22px;background:#08141196;box-shadow:0 24px 70px #0006;backdrop-filter:blur(18px) saturate(115%)}
    .auth-brand{position:relative;display:flex;flex-direction:column;justify-content:space-between;overflow:hidden;padding:clamp(34px,5vw,68px);background:linear-gradient(145deg,#173e3180,#0a1a17a3 75%);color:#f4f6ed}
    .auth-brand:before,.auth-brand:after{position:absolute;content:"";pointer-events:none;border-radius:50%}
    .auth-brand:before{width:280px;height:280px;right:-18px;top:12%;background:url("uin-mark.png") center/contain no-repeat;filter:brightness(0) invert(1);opacity:.09;animation:uin-watermark-rotate 44s linear infinite}
    .auth-brand:after{width:330px;height:330px;left:-180px;bottom:-170px;background:radial-gradient(circle,#e4b85e17,transparent 70%)}
    .brand-lockup{position:relative;z-index:1;display:flex;align-items:center;gap:17px;width:min(100%,460px);min-height:116px;padding:14px 20px;overflow:hidden;border:1px solid #ffffff2b;border-radius:16px;background:linear-gradient(135deg,#173e31c9,#07110fe8 78%);color:inherit;text-decoration:none;box-shadow:0 12px 30px #0003}
    .brand-lockup>img{display:block;width:78px;height:78px;flex:none;object-fit:contain;filter:drop-shadow(0 5px 10px #0005)}
    .brand-wordmark{display:grid;min-width:0;gap:8px}
    .brand-wordmark strong{display:block;color:#f3f5ef;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;font-size:clamp(2.6rem,5vw,3.35rem);font-weight:800;letter-spacing:-.06em;line-height:.9;white-space:nowrap}
    .brand-wordmark strong span{color:#49d5a6}
    .brand-wordmark small{color:#bad0c1;font-size:.62rem;font-weight:650;letter-spacing:.17em;text-transform:uppercase;white-space:nowrap}
    @media(max-width:760px){.brand-lockup{width:min(100%,360px);min-height:90px;gap:12px;padding:12px 15px}.brand-lockup>img{width:56px;height:56px}.brand-wordmark{gap:6px}.brand-wordmark strong{font-size:clamp(1.75rem,8vw,2.3rem)}.brand-wordmark small{font-size:.52rem;letter-spacing:.12em}}
    .brand-copy{position:relative;z-index:1;max-width:430px;margin:auto 0 18px;padding:35px 0 18px}
    .brand-kicker,.auth-kicker{display:flex;align-items:center;gap:9px;color:#e5c779;font-size:.76rem;font-weight:750;letter-spacing:.13em;text-transform:uppercase}
    .brand-kicker:before{width:27px;height:27px;flex:none;background:url("uin-mark.png") center/contain no-repeat;content:"";filter:drop-shadow(0 3px 5px #0005);animation:uin-emblem-drift 4.8s ease-in-out infinite}
    @keyframes uin-emblem-drift{0%,100%{transform:translateY(0) rotate(0)}50%{transform:translateY(-3px) rotate(4deg)}}
    .brand-copy h1{max-width:390px;margin:20px 0 16px;font-size:clamp(2.5rem,5vw,4.2rem);line-height:1.02;letter-spacing:-.065em}
    .brand-copy p{max-width:380px;margin:0;color:#d0d9d2;font-size:1rem}
    .brand-note{position:relative;z-index:1;color:#b8c8bd;font-size:.82rem}
    .brand-features{position:relative;z-index:1;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:0 0 14px;scroll-margin-top:24px}
    .brand-feature{min-width:0;padding:10px 11px;border:1px solid #ffffff27;border-radius:12px;background:#ffffff0b;backdrop-filter:blur(10px)}
    .brand-feature strong,.brand-feature small{display:block}
    .brand-feature strong{color:#f3f5ef;font-size:.78rem}
    .brand-feature small{margin-top:3px;color:#bac5be;font-size:.67rem;line-height:1.35}
    .auth-carousel{position:relative;z-index:1;width:100%;max-width:460px;margin:0 0 14px;padding:8px;border:1px solid #ffffff30;border-radius:16px;background:#07110fa6;box-shadow:0 12px 28px #0003;backdrop-filter:blur(14px)}
    .auth-carousel-viewport{overflow:hidden;border-radius:11px}
    .auth-slide{position:relative;min-height:188px;margin:0;overflow:hidden;isolation:isolate;background:#13251c}
    .auth-slide[hidden]{display:none}
    .auth-slide img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
    .auth-slide:after{position:absolute;inset:25% 0 0;z-index:0;background:linear-gradient(transparent,#07110fd9);content:""}
    .auth-slide figcaption{position:absolute;right:13px;bottom:11px;left:13px;z-index:1;display:grid;gap:2px;color:#fff;text-shadow:0 1px 5px #000}
    .auth-slide figcaption strong{font-size:.83rem}
    .auth-slide figcaption span{color:#edf4ed;font-size:.72rem}
    .auth-carousel-controls{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 2px 0}
    .auth-carousel-nav,.auth-carousel-dots{display:flex;align-items:center;gap:6px}
    .auth-carousel button{min-width:34px;min-height:32px;padding:5px 9px;border:1px solid #ffffff30;border-radius:9px;background:#ffffff0b;color:#f3f5ef;font:inherit;font-size:.75rem;font-weight:700;cursor:pointer}
    .auth-carousel button:hover{border-color:#e8c879a8;background:#ffffff17}
    .auth-carousel .auth-carousel-dot{width:8px;min-width:8px;height:8px;min-height:8px;padding:0;border:0;border-radius:50%;background:#ffffff73}
    .auth-carousel .auth-carousel-dot[aria-current=true]{width:20px;border-radius:99px;background:#e8c879}
    .auth-carousel-toggle{white-space:nowrap}
    .auth-carousel button:focus-visible,.auth-topbar a:focus-visible{outline:3px solid #e8c879;outline-offset:3px}
    .auth-panel{display:flex;align-items:center;justify-content:center;padding:clamp(28px,5vw,64px);background:#07100c91;border-left:1px solid #ffffff20}
    .auth-content{width:100%;max-width:380px}
    .auth-kicker{color:var(--green);font-size:.7rem;letter-spacing:.12em}
    .auth-content h2{margin:12px 0 6px;font-size:2rem;line-height:1.15;letter-spacing:-.05em}
    .auth-subtitle{margin:0 0 27px;color:var(--muted)}
    .auth-alert{margin:0 0 18px;padding:12px 14px;border:1px solid #b9665d80;border-radius:12px;background:#401d1dc9;color:#ffd2c9}
    .auth-form{display:grid;gap:16px}
    .auth-form>label{display:grid;gap:7px;color:#dce7df;font-size:.84rem;font-weight:700}
    .auth-form input{width:100%;min-height:50px;padding:12px 14px;border:1px solid #ffffff2c;border-radius:11px;background:#ffffff0b;color:var(--ink);font:inherit;outline:none;transition:border-color .18s,box-shadow .18s}
    .auth-form input::placeholder{color:#a7b3aa}
    .auth-form input:focus{border-color:#a4e1b4;box-shadow:0 0 0 4px #a4e1b426}
    .auth-help,.auth-destination{margin:-5px 0 0;color:var(--muted);font-size:.84rem}
    .auth-verification-actions{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}
    .auth-secondary{min-height:44px;display:flex;align-items:center;justify-content:center;padding:9px 12px;border:1px solid #ffffff30;border-radius:9999px;background:#ffffff0b;color:#f3f5ef;font:inherit;font-size:.82rem;font-weight:700;text-decoration:none;cursor:pointer}
    .auth-secondary:hover{border-color:#e8c879a8;background:#ffffff17;color:#fff}
    .auth-secondary-button{width:100%;margin:0}
    .auth-secondary:focus-visible{outline:3px solid #e8c879;outline-offset:3px}
    .password-field{position:relative}
    .password-field input{padding-right:52px}
    .password-toggle{position:absolute;top:5px;right:5px;width:40px;height:40px;display:grid;place-items:center;border:0;border-radius:9px;background:transparent;color:#b8c8bd;cursor:pointer}
    .password-toggle:hover{background:#ffffff12;color:var(--green)}
    .password-toggle svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
    .admin-setup{padding:12px 14px;border:1px solid var(--line);border-radius:11px;color:#d4e4d7}
    .admin-setup summary{cursor:pointer;font-size:.86rem;font-weight:750}
    .admin-setup label{margin-top:13px}
    .admin-setup small{display:block;margin-top:8px;color:#bac5be;font-size:.78rem}
    .auth-submit{min-height:50px;display:flex;align-items:center;justify-content:center;gap:10px;margin-top:3px;border:1px solid #bce7c5;border-radius:10px;background:#a4e1b4;box-shadow:0 5px 16px #07110f40;color:#0b2216;font:inherit;font-weight:700;cursor:pointer;transition:background .18s,box-shadow .18s}
    .auth-submit:hover{background:#b4e8c1;box-shadow:0 7px 20px #07110f50}
    .auth-submit:focus-visible,.auth-switch a:focus-visible,.password-toggle:focus-visible{outline:3px solid #e4b85e;outline-offset:3px}
    .auth-switch{margin:22px 0 0;padding-top:18px;border-top:1px solid #ffffff20;color:var(--muted);text-align:center;font-size:.88rem}
    .auth-switch a{margin-left:5px;color:var(--green);font-weight:750;text-decoration:none}
    .auth-switch a:hover{text-decoration:underline}
    @media(max-width:760px){body{padding:14px;background-attachment:scroll}.auth-topbar{margin-bottom:10px;padding:6px 7px 6px 11px}.auth-topbar-brand{font-size:.9rem}.auth-topbar-brand img{width:28px;height:28px}.auth-topbar nav{gap:3px}.auth-topbar nav a{padding:8px 9px;font-size:.75rem}.auth-layout{min-height:calc(100svh - 82px);grid-template-columns:1fr;border-radius:16px}.auth-brand{min-height:0;padding:24px 25px}.auth-brand:before{width:210px;height:210px;right:-34px;top:4%}.brand-copy{margin:24px 0 16px;padding:0}.brand-copy h1{margin:12px 0 8px;font-size:2rem}.brand-copy p{font-size:.88rem}.brand-note{display:none}.brand-features{margin-bottom:12px}.brand-feature{padding:8px}.brand-feature small{font-size:.62rem}.auth-carousel{max-width:none;margin-bottom:0}.auth-slide{min-height:164px}.auth-carousel-controls{gap:5px}.auth-carousel-nav,.auth-carousel-dots{gap:4px}.auth-carousel button{min-width:32px;padding:5px 7px;font-size:.7rem}.auth-carousel-toggle{font-size:.68rem!important}.auth-panel{padding:27px 24px 32px;border-left:0;border-top:1px solid #ffffff20}.auth-content h2{font-size:1.75rem}}
    :root{--color-void-canvas:#07110f;--color-graphite:#10211b;--color-frosted-glass:#d4d4d4;--color-snow-white:#fff;--color-bone:#f3f5ef;--color-ash:#bac5be;--color-slate:#99a99f;--color-smoke:#b2c2b7;--color-hairline:#ffffff24;--color-gold:#e8c879;--font-dm-sans:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;--font-geist:Inter,ui-sans-serif,system-ui,sans-serif;--radius-ui:10px;--radius-panels:24px;--radius-buttons:9999px;--shadow-subtle:inset 0 0 0 1px #ffffff1a}
    body{background:linear-gradient(112deg,#06100fde,#10231bd9 54%,#07110fd4),url("pengingat-background.jpeg") center 52%/cover fixed no-repeat,var(--color-void-canvas);color:var(--color-bone);font-family:var(--font-dm-sans)}
    .auth-layout{border-color:var(--color-hairline);border-radius:24px;background:#081411c4;box-shadow:0 24px 70px #0006}
    .auth-brand{background:linear-gradient(145deg,#173e3170,#0a1a17a3 75%);color:var(--color-bone)}
    .auth-brand:after{background:radial-gradient(circle,#e8c87920,transparent 70%)}
    .brand-lockup{border-color:var(--color-hairline);border-radius:19px;background:#10221bc9;box-shadow:var(--shadow-subtle)}
    .brand-copy h1,.auth-content h2{font-family:var(--font-dm-sans);font-weight:700;letter-spacing:-.04em}
    .brand-copy p{color:var(--color-ash);font-weight:400;line-height:1.5}
    .brand-kicker,.auth-kicker{color:var(--color-gold);font-weight:600;letter-spacing:.06em}
    .brand-note,.auth-subtitle,.auth-switch{color:var(--color-ash)}
    .auth-panel{border-color:var(--color-hairline);background:#07120fc7}
    .auth-form>label,.admin-setup{color:var(--color-bone)}
    .auth-form input{border-color:#ffffff24;border-radius:10px;background:#10211bc7;color:var(--color-bone)}
    .auth-form input::placeholder,.admin-setup small{color:var(--color-slate)}
    .auth-form input:focus{border-color:#a4e1b4;box-shadow:0 0 0 3px #a4e1b426}
    .auth-submit{border-color:#f0d591;border-radius:9999px;background:#e8c879;box-shadow:0 6px 18px #e8c87924;color:#14251c;font-family:var(--font-dm-sans);font-weight:700;letter-spacing:0;text-transform:none}
    .auth-submit:hover{border-color:#f4dfaa;background:#f0d591;box-shadow:0 7px 22px #e8c87936}
    .auth-submit:focus-visible,.auth-switch a:focus-visible,.password-toggle:focus-visible{outline-color:#e8c879}
    .auth-switch{border-color:var(--color-hairline)}
    .auth-switch a{color:#a4e1b4;text-decoration:underline;text-underline-offset:3px}
    @media(prefers-reduced-motion:reduce){*,*:before,*:after{scroll-behavior:auto!important;transition:none!important;animation:none!important}}
      /* ===== Polesan UI/UX ===== */
    .auth-form select{width:100%;min-height:50px;padding:12px 40px 12px 14px;border:1px solid #ffffff24;border-radius:10px;background:#10221bc7 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23bac5be' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") right 14px center/16px no-repeat;color:var(--ink);font:inherit;appearance:none;outline:none;transition:border-color .18s,box-shadow .18s}
    .auth-form select:focus{border-color:#a4e1b4;box-shadow:0 0 0 3px #a4e1b426}
    .auth-form input:user-invalid{border-color:#ff9b90;box-shadow:0 0 0 3px #ff9b9033}
    .auth-content:has(.auth-group){max-width:460px}
    .auth-group{display:grid;grid-template-columns:1fr 1fr;gap:14px;min-width:0;margin:0;padding:16px;border:1px solid #ffffff24;border-radius:14px}
    .auth-group legend{padding:0 8px;color:var(--color-gold);font-size:.8rem;font-weight:700}
    .auth-group>label{display:grid;gap:7px;color:#dce7df;font-size:.84rem;font-weight:700}
    .auth-group>label:has(input[type=checkbox]){grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:14px;cursor:pointer}
    .auth-form input[type=checkbox]{appearance:none;position:relative;flex:none;width:44px;min-height:0;height:26px;padding:0;border:0;border-radius:99px;background:#ffffff2e;cursor:pointer;transition:background .2s}
    .auth-form input[type=checkbox]::after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#f3f5ef;transition:transform .2s,background .2s}
    .auth-form input[type=checkbox]:checked{background:#a4e1b4}
    .auth-form input[type=checkbox]:checked::after{transform:translateX(18px);background:#0b2216}
    .auth-form input[type=checkbox]:focus-visible{outline:3px solid #e8c879;outline-offset:3px}
    #otp{padding-left:calc(14px + .5em);text-align:center;font-size:1.7rem;font-weight:700;letter-spacing:.5em;font-variant-numeric:tabular-nums}
    .auth-alert.ok{border-color:#a4e1b480;background:#12392ad0;color:#d6f3dd}
    .auth-submit:disabled,.auth-secondary:disabled{opacity:.6;cursor:progress}
    .pw-hint{min-height:1.2em;color:var(--color-slate);font-weight:600}
    .pw-hint.buruk{color:#ff9b90}.pw-hint.baik{color:#a4e1b4}
    @media(max-width:760px){.auth-panel{order:-1;border-top:0;border-bottom:1px solid #ffffff20}.auth-carousel{display:none}.auth-brand{padding-top:22px}.auth-group{grid-template-columns:1fr}}
    .brand-lockup .brand-wordmark strong,.auth-topbar-brand{line-height:1.15;letter-spacing:-.02em;font-kerning:normal;text-rendering:optimizeLegibility}
    .brand-lockup .brand-wordmark strong{padding:.04em 0;overflow:visible}
    .brand-wordmark{gap:6px}
    .auth-topbar-brand .brand-text{display:inline;color:#f3f5ef}
    .auth-topbar-brand .brand-text span{color:#49d5a6}
  </style>
</head>
<body>
  <header class="auth-topbar">
    <a class="auth-topbar-brand" href="./" aria-label="Taskora, beranda"><img src="taskora-mark.png" alt=""><span class="brand-text">Task<span>ora</span></span></a>
    <nav aria-label="Navigasi publik Taskora">
      <a href="#auth-features">Fitur</a>
      <a href="?auth=masuk"<?= !$daftar && !$verifikasi ? ' aria-current="page"' : '' ?>>Masuk</a>
      <a class="auth-nav-cta" href="?auth=daftar"<?= $daftar ? ' aria-current="page"' : '' ?>>Buat akun</a>
    </nav>
  </header>
  <div class="auth-layout">
    <section class="auth-brand" aria-label="Taskora">
      <a class="brand-lockup" href="./" aria-label="Taskora — Make Every Task Count, beranda">
        <img src="taskora-mark.png" alt="">
        <span class="brand-wordmark"><strong>Task<span>ora</span></strong><small>Make Every Task Count</small></span>
      </a>
      <div class="brand-copy">
        <span class="brand-kicker">UIN Sunan Gunung Djati Bandung</span>
        <h1>Ruang yang rapi untuk hari kuliahmu.</h1>
        <p>Jadwal, tugas, kehadiran, dan catatan tersusun dalam satu alur yang mudah diikuti.</p>
      </div>
      <div class="brand-features" id="auth-features" aria-label="Fitur Taskora">
        <div class="brand-feature"><strong>Jadwal</strong><small>Atur kelas dan aktivitas.</small></div>
        <div class="brand-feature"><strong>Tugas</strong><small>Pantau tenggat penting.</small></div>
        <div class="brand-feature"><strong>Pengingat</strong><small>Sesuaikan waktunya.</small></div>
      </div>
      <section class="auth-carousel" data-auth-carousel aria-label="Cerita belajar Taskora" aria-roledescription="carousel">
        <div class="auth-carousel-viewport">
          <figure class="auth-slide" data-carousel-slide aria-roledescription="slide" aria-label="1 dari 4">
            <img src="assets/belajar-catatan.jpg" alt="Mahasiswa mencatat materi di meja belajar dengan laptop dan buku terbuka." fetchpriority="high">
            <figcaption><strong>Mulai dari satu catatan</strong><span>Simpan ide kuliah agar mudah ditemukan lagi.</span></figcaption>
          </figure>
          <figure class="auth-slide" data-carousel-slide aria-roledescription="slide" aria-label="2 dari 4" hidden>
            <img src="assets/belajar-peta.jpg" alt="Mahasiswa menyusun rencana belajar di meja, dengan peta dan jadwal di dinding." loading="lazy">
            <figcaption><strong>Rencanakan langkah berikutnya</strong><span>Jadwal dan tenggat terlihat dalam satu alur.</span></figcaption>
          </figure>
          <figure class="auth-slide" data-carousel-slide aria-roledescription="slide" aria-label="3 dari 4" hidden>
            <img src="assets/belajar-meja.jpg" alt="Mahasiswa belajar di meja yang dipenuhi buku, laptop, dan catatan." loading="lazy">
            <figcaption><strong>Jaga ritme belajar</strong><span>Pengingat membantu tugas tetap terpantau.</span></figcaption>
          </figure>
          <figure class="auth-slide" data-carousel-slide aria-roledescription="slide" aria-label="4 dari 4" hidden>
            <img src="assets/belajar-malam.jpg" alt="Mahasiswa menulis catatan di meja belajar pada malam hari." loading="lazy">
            <figcaption><strong>Kerjakan satu hal pada satu waktu</strong><span>Fokus pada proses, bukan menumpuk semuanya.</span></figcaption>
          </figure>
        </div>
        <div class="auth-carousel-controls">
          <div class="auth-carousel-nav">
            <button type="button" data-carousel-prev aria-label="Gambar sebelumnya">‹</button>
            <button type="button" data-carousel-next aria-label="Gambar berikutnya">›</button>
            <div class="auth-carousel-dots" role="group" aria-label="Pilih gambar">
              <button type="button" class="auth-carousel-dot" data-carousel-to="0" aria-label="Tampilkan gambar 1" aria-current="true"></button>
              <button type="button" class="auth-carousel-dot" data-carousel-to="1" aria-label="Tampilkan gambar 2"></button>
              <button type="button" class="auth-carousel-dot" data-carousel-to="2" aria-label="Tampilkan gambar 3"></button>
              <button type="button" class="auth-carousel-dot" data-carousel-to="3" aria-label="Tampilkan gambar 4"></button>
            </div>
          </div>
          <button type="button" class="auth-carousel-toggle" data-carousel-toggle aria-pressed="false">Jeda</button>
        </div>
      </section>
      <small class="brand-note">Fokus pada proses. Satu hari pada satu waktu.</small>
    </section>
    <main class="auth-panel">
      <div class="auth-content">
        <span class="auth-kicker"><?= $verifikasi ? 'Langkah terakhir' : ($daftar ? 'Mulai di sini' : 'Selamat datang kembali') ?></span>
        <h2 id="auth-form-title"><?= $verifikasi ? 'Verifikasi akunmu' : ($daftar ? 'Buat akunmu' : 'Masuk ke akun') ?></h2>
        <p class="auth-subtitle"><?= $verifikasi ? 'Masukkan kode untuk menyelesaikan pendaftaran.' : ($daftar ? 'Siapkan akun untuk mengatur aktivitas kuliah.' : 'Lanjutkan rencana kuliahmu dengan tenang.') ?></p>
        <?php if($pesan): ?><p class="auth-alert<?= $pesanOk?' ok':'' ?>" role="<?= $pesanOk?'status':'alert' ?>"><?= e($pesan) ?></p><?php endif; ?>
        <?php if($verifikasi): ?>
          <p class="auth-destination">Kode dikirim melalui <?= $pending['channel']==='email'?'email':'WhatsApp' ?> ke <strong><?= e($maskedRecipient) ?></strong>. Kode berlaku 10 menit.</p>
          <form class="auth-form" method="post">
            <input type="hidden" name="t" value="<?= e($_SESSION['t']) ?>">
            <input type="hidden" name="aksi" value="verifikasi_pendaftaran">
            <label for="otp">Kode OTP<input id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required autofocus placeholder="000000"></label>
            <button class="auth-submit">Verifikasi dan buat akun <span aria-hidden="true">→</span></button>
          </form>
          <div class="auth-verification-actions">
            <form method="post">
              <input type="hidden" name="t" value="<?= e($_SESSION['t']) ?>">
              <input type="hidden" name="aksi" value="kirim_ulang_otp">
              <button id="resend" class="auth-secondary auth-secondary-button" data-sisa="<?= max(0,60-(time()-(int)$pending['created_at'])) ?>">Kirim ulang kode</button>
            </form>
            <a class="auth-secondary" href="?auth=daftar">Kembali ke daftar</a>
          </div>
          <p class="auth-switch">Ingat kata sandi? <a href="?auth=masuk">Masuk →</a></p>
        <?php else: ?>
          <?php if($daftar): ?><p class="auth-help">Setelah memilih Daftar, kode verifikasi akan dikirim dan kamu diarahkan ke layar khusus untuk memasukkannya.</p><?php endif; ?>
          <form class="auth-form" method="post">
            <?= $isi ?>
            <button class="auth-submit"><?= $daftar ? 'Daftar' : 'Masuk' ?><span aria-hidden="true">→</span></button>
          </form>
          <p class="auth-switch"><?= $daftar ? 'Sudah punya akun?' : 'Belum punya akun?' ?><a href="?auth=<?= $daftar ? 'masuk' : 'daftar' ?>"><?= $daftar ? 'Masuk' : 'Daftar' ?> →</a></p>
        <?php endif; ?>
      </div>
    </main>
  </div>
  <script>
    (()=>{
      const carousel=document.querySelector('[data-auth-carousel]');
      if(!carousel)return;
      const slides=[...carousel.querySelectorAll('[data-carousel-slide]')];
      const dots=[...carousel.querySelectorAll('[data-carousel-to]')];
      const pauseButton=carousel.querySelector('[data-carousel-toggle]');
      const motion=window.matchMedia?window.matchMedia('(prefers-reduced-motion: reduce)'):{matches:false};
      let active=0,manuallyPaused=false,pointerInside=false,focusInside=false,timer=0;
      const stop=()=>{if(timer)window.clearTimeout(timer);timer=0};
      const canAdvance=()=>!manuallyPaused&&!pointerInside&&!focusInside&&!document.hidden&&!motion.matches;
      const schedule=()=>{stop();if(canAdvance())timer=window.setTimeout(()=>{show(active+1);schedule()},6000)};
      const show=index=>{
        active=(index+slides.length)%slides.length;
        slides.forEach((slide,i)=>{slide.hidden=i!==active});
        dots.forEach((dot,i)=>{if(i===active)dot.setAttribute('aria-current','true');else dot.removeAttribute('aria-current')});
      };
      carousel.querySelector('[data-carousel-prev]').addEventListener('click',()=>{show(active-1);schedule()});
      carousel.querySelector('[data-carousel-next]').addEventListener('click',()=>{show(active+1);schedule()});
      dots.forEach(dot=>dot.addEventListener('click',()=>{show(Number(dot.dataset.carouselTo));schedule()}));
      pauseButton.addEventListener('click',()=>{
        manuallyPaused=!manuallyPaused;
        pauseButton.setAttribute('aria-pressed',String(manuallyPaused));
        pauseButton.textContent=manuallyPaused?'Lanjutkan':'Jeda';
        pauseButton.setAttribute('aria-label',manuallyPaused?'Lanjutkan slideshow':'Jeda slideshow');
        schedule();
      });
      carousel.addEventListener('pointerenter',()=>{pointerInside=true;stop()});
      carousel.addEventListener('pointerleave',()=>{pointerInside=false;schedule()});
      carousel.addEventListener('focusin',()=>{focusInside=true;stop()});
      carousel.addEventListener('focusout',event=>{if(!carousel.contains(event.relatedTarget)){focusInside=false;schedule()}});
      document.addEventListener('visibilitychange',schedule);
      if(motion.addEventListener)motion.addEventListener('change',schedule);
      else if(motion.addListener)motion.addListener(schedule);
      show(0);
      schedule();
    })();
    document.querySelectorAll('.password-toggle').forEach(button=>button.addEventListener('click',()=>{
      const field=button.parentElement.querySelector('input'),show=field.type==='password';
      field.type=show?'text':'password';
      button.setAttribute('aria-pressed',String(show));
      button.setAttribute('aria-label',show?'Sembunyikan kata sandi':'Tampilkan kata sandi');
    }));
      const channel=document.getElementById('otp_channel'),recipient=document.getElementById('otp_recipient'),recipientLabel=document.getElementById('otp-recipient-label');
      if(channel&&recipient&&recipientLabel){
        const updateRecipient=()=>{
          const email=channel.value==='email';
          recipient.type=email?'email':'tel';
          recipient.autocomplete=email?'email':'tel';
          recipient.inputMode=email?'email':'tel';
          recipient.maxLength=email?254:20;
          recipient.placeholder=email?'nama@example.com':'+6281234567890';
          recipientLabel.firstChild.textContent=email?'Alamat email':'Nomor WhatsApp (format internasional)';
        };
        channel.addEventListener('change',updateRecipient);
        updateRecipient();
      }
  </script>
  <script>
    (()=>{
      const otp=document.getElementById('otp');
      if(otp)otp.addEventListener('input',()=>{otp.value=otp.value.replace(/\D/g,'').slice(0,6);if(otp.value.length===6&&otp.form.reportValidity())otp.form.requestSubmit()});
      const r=document.getElementById('resend');
      if(r){let s=+r.dataset.sisa||0;const t=r.textContent;(function tick(){if(s>0){r.disabled=true;r.textContent=t+' ('+s+' dtk)';s--;setTimeout(tick,1000)}else{r.disabled=false;r.textContent=t}})()}
      const p=document.getElementById('sandi'),u=document.getElementById('ulang');
      if(p&&u){const h=document.createElement('small');h.className='pw-hint';h.setAttribute('aria-live','polite');u.after(h);
        const cek=()=>{h.className='pw-hint';if(!u.value){h.textContent='';return}
          if(u.value===p.value){h.textContent='Kata sandi cocok.';h.classList.add('baik')}else{h.textContent='Kata sandi belum sama.';h.classList.add('buruk')}};
        p.addEventListener('input',cek);u.addEventListener('input',cek)}
      document.querySelectorAll('form').forEach(f=>f.addEventListener('submit',e=>{
        const b=e.submitter||f.querySelector('.auth-submit');
        if(e.defaultPrevented||!b||f.dataset.k)return;
        f.dataset.k='1';setTimeout(()=>{b.disabled=true;b.textContent='Memproses…'},0)}));
      addEventListener('pageshow',ev=>{if(ev.persisted)location.reload()});
    })();
  </script>
</body>
</html>
<?php
  exit;
}
if($me['role']!=='admin' && $page==='admin') $page='hari';

if ($_SERVER['REQUEST_METHOD']==='POST' && !isset($_GET['chat'])) {
  $fotoBaru=null; $fotoLama=null; $fotoTersimpan=null; $avatarDihapus=[];
  try {
    need(in_array($me['role'],['user','admin'],true), 'Akun tidak memiliki akses ke fitur ini.');
    $token=$_POST['t'] ?? '';
    need(is_string($token) && hash_equals($_SESSION['t'],$token), 'Sesi kedaluwarsa, muat ulang halaman.');
    $f = array_map('trim', $_POST); $id = (int)($f['id'] ?? 0);
    $db->begin_transaction();
    switch ($f['aksi']) {
      case 'mk':
        need($f['kode']!=='' && $f['nama']!=='', 'Kode dan nama wajib diisi.');
        run("INSERT INTO mata_kuliah(id,mahasiswa_id,kode,nama,dosen) VALUES(?,?,?,?,?)",nextId('mata_kuliah'),$uid,$f['kode'],$f['nama'],$f['dosen']); break;
      case 'hapus_mk':
        need(milikMk($id,$uid), 'Mata kuliah tidak ditemukan.');
        run("DELETE FROM log_pengingat WHERE (jenis IN ('JADWAL','ABSEN') AND ref_id IN (SELECT id FROM jadwal_kuliah WHERE mk_id=?)) OR (jenis IN (".JT.") AND ref_id IN (SELECT id FROM tugas WHERE mk_id=?)) OR (jenis='ALPA' AND ref_id IN (SELECT id FROM mata_kuliah WHERE id=? AND mahasiswa_id=?))",$id,$id,$id,$uid);
        run("DELETE FROM absensi WHERE jadwal_id IN (SELECT j.id FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.id=? AND m.mahasiswa_id=?)",$id,$uid);
        run("DELETE FROM jadwal_kuliah WHERE mk_id=?",$id); run("DELETE FROM tugas WHERE mk_id=?",$id); run("DELETE FROM catatan WHERE mk_id=?",$id); run("DELETE FROM riwayat_laporan WHERE mk_id=?",$id);
        run("DELETE FROM mata_kuliah WHERE id=? AND mahasiswa_id=?",$id,$uid); break;
      case 'jadwal':
        need(milikMk((int)$f['mk'],$uid), 'Mata kuliah tidak ditemukan.');
        need($f['mulai']<$f['selesai'], 'Jam selesai harus setelah jam mulai.');
        need(!all("SELECT j.id FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.mahasiswa_id=? AND j.hari=? AND j.jam_mulai<? AND j.jam_selesai>?",$uid,$f['hari'],$f['selesai'],$f['mulai']), 'Jadwal bentrok dengan kuliah lain di hari itu.');
        run("INSERT INTO jadwal_kuliah(id,mk_id,hari,jam_mulai,jam_selesai,ruangan) VALUES(?,?,?,?,?,?)",nextId('jadwal_kuliah'),$f['mk'],$f['hari'],$f['mulai'],$f['selesai'],$f['ruang']); break;
      case 'hapus_jadwal':
        need(milikJadwal($id,$uid), 'Jadwal tidak ditemukan.');
        run("DELETE FROM log_pengingat WHERE jenis IN ('JADWAL','ABSEN') AND ref_id=?",$id);
        run("DELETE FROM absensi WHERE jadwal_id=?",$id); run("DELETE FROM jadwal_kuliah WHERE id=?",$id); break;
      case 'tugas':
        need(milikMk((int)$f['mk'],$uid), 'Mata kuliah tidak ditemukan.');
        need($f['judul']!=='' && strtotime($f['deadline']), 'Judul dan deadline wajib diisi.');
        run("INSERT INTO tugas(id,mk_id,judul,deskripsi,deadline_epoch,prioritas) VALUES(?,?,?,?,?,?)",nextId('tugas'),$f['mk'],$f['judul'],$f['deskripsi'],strtotime($f['deadline']),$f['prioritas']); break;
      case 'selesai':
        need(milikTugas($id,$uid), 'Tugas tidak ditemukan.');
        run("UPDATE tugas SET status='selesai' WHERE id=?",$id); break;
      case 'deadline':
        need(milikTugas($id,$uid), 'Tugas tidak ditemukan.');
        need(strtotime($f['deadline']), 'Isi deadline baru.');
        run("UPDATE tugas SET deadline_epoch=? WHERE id=?",strtotime($f['deadline']),$id);
        run("DELETE FROM log_pengingat WHERE jenis IN (".JT.") AND ref_id=?",$id); break;
      case 'prioritas':
        need(milikTugas($id,$uid), 'Tugas tidak ditemukan.');
        need(in_array($f['prioritas'] ?? '',['1','2','3'],true), 'Prioritas tidak valid.');
        run("UPDATE tugas SET prioritas=? WHERE id=?",$f['prioritas'],$id); break;
      case 'hapus_tugas':
        need(milikTugas($id,$uid), 'Tugas tidak ditemukan.');
        run("DELETE FROM log_pengingat WHERE jenis IN (".JT.") AND ref_id=?",$id); run("DELETE FROM tugas WHERE id=?",$id); break;
      case 'buat_kelompok':
        $nama=trim((string)($f['nama_kelompok'] ?? ''));
        need($nama!=='' && strlen($nama)<=100, 'Nama kelompok wajib diisi (maksimal 100 karakter).');
        $kelompok=(int)nextId('kelompok_belajar');
        run("INSERT INTO kelompok_belajar(id,pemilik_id,nama,dibuat_epoch) VALUES(?,?,?,?)",$kelompok,$uid,$nama,time());
        run("INSERT INTO anggota_kelompok(kelompok_id,mahasiswa_id,peran) VALUES(?,?,'pemilik')",$kelompok,$uid);
        $_SESSION['msg']='Kelompok berhasil dibuat.';
        break;
      case 'tambah_anggota_kelompok':
        $kelompok=(int)($f['kelompok_id'] ?? 0); $identitas=trim((string)($f['identitas_anggota'] ?? $f['nim_anggota'] ?? ''));
        need(pemilikKelompok($kelompok,$uid), 'Hanya pemilik kelompok yang dapat menambahkan anggota.');
        need($identitas!=='' && strlen($identitas)<=254, 'Masukkan NIM, email, atau nomor telepon akun yang valid.');
        $anggota=mahasiswaByIdentifier($identitas);
        need((bool)$anggota, 'Akun dengan identitas tersebut tidak ditemukan.');
        need((int)$anggota['id']!==$uid, 'Kamu sudah menjadi pemilik kelompok ini.');
        run("INSERT IGNORE INTO anggota_kelompok(kelompok_id,mahasiswa_id,peran) VALUES(?,?,'anggota')",$kelompok,$anggota['id']);
        $_SESSION['msg']='Anggota berhasil ditambahkan ke kelompok.';
        break;
      case 'hapus_anggota_kelompok':
        $kelompok=(int)($f['kelompok_id'] ?? 0); $anggota=(int)($f['anggota_id'] ?? 0);
        need(pemilikKelompok($kelompok,$uid), 'Hanya pemilik kelompok yang dapat mengelola anggota.');
        need((bool)all("SELECT mahasiswa_id FROM anggota_kelompok WHERE kelompok_id=? AND mahasiswa_id=? AND peran='anggota'",$kelompok,$anggota), 'Anggota tidak ditemukan.');
        run("UPDATE tugas_kelompok SET ditugaskan_ke=? WHERE kelompok_id=? AND ditugaskan_ke=? AND status='belum'",$uid,$kelompok,$anggota);
        run("DELETE FROM anggota_kelompok WHERE kelompok_id=? AND mahasiswa_id=? AND peran='anggota'",$kelompok,$anggota);
        $_SESSION['msg']='Anggota dikeluarkan. Tugas aktifnya dialihkan kepada pemilik kelompok.';
        break;
      case 'hapus_kelompok':
        need(pemilikKelompok($id,$uid), 'Hanya pemilik kelompok yang dapat menghapus kelompok.');
        run("DELETE FROM kelompok_belajar WHERE id=? AND pemilik_id=?",$id,$uid);
        $_SESSION['msg']='Kelompok beserta daftar tugasnya berhasil dihapus.';
        break;
      case 'tugas_kelompok':
        $kelompok=(int)($f['kelompok_id'] ?? 0); $judul=trim((string)($f['judul'] ?? ''));
        $deadline=parseWaktuLokal($f['deadline'] ?? null); $ditugaskan=(int)($f['ditugaskan_ke'] ?? 0);
        need(pemilikKelompok($kelompok,$uid), 'Hanya pemilik kelompok yang dapat membagikan tugas.');
        need($judul!=='' && strlen($judul)<=180, 'Judul tugas wajib diisi (maksimal 180 karakter).');
        need($deadline!==false, 'Tanggal dan waktu deadline tidak valid.');
        need((bool)all("SELECT mahasiswa_id FROM anggota_kelompok WHERE kelompok_id=? AND mahasiswa_id=?",$kelompok,$ditugaskan), 'Pilih anggota kelompok yang valid.');
        run("INSERT INTO tugas_kelompok(kelompok_id,dibuat_oleh,ditugaskan_ke,judul,deskripsi,deadline_epoch,status,dibuat_epoch) VALUES(?,?,?,?,?,?,'belum',?)",
          $kelompok,$uid,$ditugaskan,$judul,$f['deskripsi'] ?? '',$deadline,time());
        $_SESSION['msg']='Tugas berhasil dibagikan dengan deadline.';
        break;
      case 'selesai_tugas_kelompok':
        $tugasKelompok=all("SELECT t.ditugaskan_ke,k.pemilik_id FROM tugas_kelompok t JOIN kelompok_belajar k ON k.id=t.kelompok_id JOIN anggota_kelompok a ON a.kelompok_id=k.id AND a.mahasiswa_id=? WHERE t.id=?",$uid,$id)[0] ?? null;
        need((bool)$tugasKelompok, 'Tugas kelompok tidak ditemukan.');
        need((int)$tugasKelompok['ditugaskan_ke']===$uid || (int)$tugasKelompok['pemilik_id']===$uid, 'Hanya penerima tugas atau pemilik kelompok yang dapat menandai tugas selesai.');
        run("UPDATE tugas_kelompok SET status='selesai',selesai_epoch=? WHERE id=? AND status='belum'",time(),$id);
        $_SESSION['msg']='Tugas kelompok ditandai selesai.';
        break;
      case 'hapus_tugas_kelompok':
        $tugasKelompok=all("SELECT kelompok_id FROM tugas_kelompok WHERE id=?",$id)[0] ?? null;
        need((bool)$tugasKelompok && pemilikKelompok((int)$tugasKelompok['kelompok_id'],$uid), 'Hanya pemilik kelompok yang dapat menghapus tugas.');
        run("DELETE FROM tugas_kelompok WHERE id=?",$id);
        $_SESSION['msg']='Tugas kelompok berhasil dihapus.';
        break;
      case 'notifikasi_baca':
        need((bool)all("SELECT id FROM riwayat_notifikasi WHERE id=? AND mahasiswa_id=?",$id,$uid), 'Notifikasi tidak ditemukan.');
        run("UPDATE riwayat_notifikasi SET dibaca_epoch=? WHERE id=? AND mahasiswa_id=? AND dibaca_epoch IS NULL",time(),$id,$uid);
        break;
      case 'notifikasi_baca_semua':
        run("UPDATE riwayat_notifikasi SET dibaca_epoch=? WHERE mahasiswa_id=? AND dibaca_epoch IS NULL",time(),$uid);
        $_SESSION['msg']='Semua notifikasi ditandai telah dibaca.';
        break;
      case 'agenda':
        $mkId=(int)($f['mk'] ?? 0);
        need($mkId===0 || milikMk($mkId,$uid), 'Mata kuliah tidak ditemukan.');
        need(in_array($f['jenis'] ?? '',['agenda','ujian'],true), 'Jenis agenda tidak valid.');
        need($f['judul']!=='' && strlen($f['judul'])<=220, 'Judul wajib diisi (maksimal 220 karakter).');
        need(strlen($f['lokasi'] ?? '')<=180, 'Lokasi maksimal 180 karakter.');
        $mulai=parseWaktuLokal($f['mulai'] ?? null);
        $selesai=parseWaktuLokal($f['selesai'] ?? null);
        need($mulai!==false && $selesai!==false && $selesai>$mulai, 'Rentang tanggal dan waktu tidak valid.');
        run("INSERT INTO agenda(mahasiswa_id,mk_id,judul,jenis,mulai_epoch,selesai_epoch,lokasi,detail) VALUES(?,?,?,?,?,?,?,?)",
          $uid,$mkId?:null,$f['judul'],$f['jenis'],$mulai,$selesai,$f['lokasi'] ?? '',$f['detail'] ?? ''); break;
      case 'hapus_agenda':
        need(milikAgenda($id,$uid), 'Agenda tidak ditemukan.');
        run("DELETE FROM log_pengingat WHERE jenis IN ('AGENDA_H1','AGENDA_H2') AND ref_id=?",$id);
        run("DELETE FROM agenda WHERE id=? AND mahasiswa_id=?",$id,$uid); break;
      case 'absen':
        need(milikJadwal($id,$uid), 'Jadwal tidak ditemukan.');
        need(in_array($f['status'],['hadir','izin','sakit','alpa']), 'Status tidak valid.');
        run("INSERT INTO absensi(id,jadwal_id,tanggal,status) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status)",nextId('absensi'),$id,date('Y-m-d'),$f['status']); break;
      case 'muat_matkul':
        muatMatkul($me['kelas_krs'] ?? 'B');
        run("INSERT IGNORE INTO meta_web VALUES(?)","krs_20261_".$uid);
        $_SESSION['msg']='Data mata kuliah dan jadwal KRS kelas '.e($me['kelas_krs'] ?? 'B').' dimuat.';
        break;
      case 'pilih_kelas_krs':
        $kelas=strtoupper((string)($f['kelas_krs'] ?? ''));
        need(isset(krsKelasData()[$kelas]), 'Pilih kelas KRS A, B, C, atau D.');
        $kelasLama=(string)($me['kelas_krs'] ?? 'B');
        if($kelas!==$kelasLama) {
          tagJadwalKrsLama();
          run("DELETE FROM log_pengingat WHERE jenis IN ('JADWAL','ABSEN') AND ref_id IN
            (SELECT id FROM jadwal_kuliah WHERE krs_kelas IS NOT NULL AND mk_id IN
              (SELECT id FROM mata_kuliah WHERE mahasiswa_id=?))",$uid);
        }
        muatMatkul($kelas);
        run("UPDATE mahasiswa SET kelas_krs=? WHERE id=?",$kelas,$uid);
        run("INSERT IGNORE INTO meta_web VALUES(?)","krs_20261_".$uid);
        $_SESSION['msg']='Jadwal KRS kelas '.$kelas.' diterapkan. Jadwal yang ditambahkan manual tetap tersimpan.';
        break;
      case 'catatan':
        need(milikMk((int)$f['mk'],$uid), 'Mata kuliah tidak ditemukan.');
        need($f['isi']!=='', 'Isi catatan wajib diisi.');
        need($f['link']==='' || preg_match('~^https?://~i',$f['link']), 'Tautan harus diawali http:// atau https://');
        $tanggal=$f['tanggal'] ?? date('Y-m-d');
        need(preg_match('/^\d{4}-\d{2}-\d{2}$/D',$tanggal) && strtotime($tanggal)!==false && date('Y-m-d',strtotime($tanggal))===$tanggal && (int)substr($tanggal,0,4)>=2000 && (int)substr($tanggal,0,4)<=2100, 'Tanggal catatan tidak valid.');
        need(strlen($f['kategori'] ?? '')<=80, 'Kategori maksimal 80 karakter.');
        run("INSERT INTO catatan(mk_id,isi,link,dibuat,kategori,tanggal) VALUES(?,?,?,?,?,?)",$f['mk'],$f['isi'],$f['link'],time(),$f['kategori']?:'Umum',$tanggal); break;
      case 'hapus_catatan':
        need(milikCatatan($id,$uid), 'Catatan tidak ditemukan.');
        run("DELETE FROM catatan WHERE id=?",$id); break;
      case 'nilai_mk':
        need(milikMk($id,$uid), 'Mata kuliah tidak ditemukan.');
        foreach(['nilai','target'] as $field) {
          $value=$f[$field] ?? '';
          need($value==='' || (is_numeric($value) && (float)$value>=0 && (float)$value<=100), 'Nilai dan target harus berada di antara 0-100.');
        }
        run("UPDATE mata_kuliah SET nilai_terkini=NULLIF(?,''),target_nilai=NULLIF(?, '') WHERE id=? AND mahasiswa_id=?",
          $f['nilai'] ?? '',$f['target'] ?? '',$id,$uid); break;
      case 'simpan_fokus':
        $mulai=(int)($f['mulai_epoch'] ?? 0); $selesai=time();
        need($mulai>0 && $mulai<=$selesai-1500 && $mulai>=$selesai-7200, 'Sesi fokus belum mencapai 25 menit atau sudah kedaluwarsa.');
        run("INSERT IGNORE INTO sesi_fokus(mahasiswa_id,mulai_epoch,durasi_detik,status) VALUES(?,?,?, 'selesai')",
          $uid,$mulai,1500);
        run("INSERT IGNORE INTO riwayat_notifikasi(mahasiswa_id,kunci,kategori,pesan,dibuat_epoch) VALUES(?,?, 'belajar',?,?)",
          $uid,'fokus-'.$mulai,'Sesi belajar fokus 25 menit selesai.',$selesai);
        $_SESSION['msg']='Sesi fokus 25 menit tersimpan.'; break;
      case 'snapshot':
        run("INSERT INTO riwayat_laporan(mk_id,tanggal,hadir,total_absen,tugas_selesai,tugas_belum) SELECT m.id,?,
          (SELECT COUNT(*) FROM absensi a JOIN jadwal_kuliah j ON j.id=a.jadwal_id WHERE j.mk_id=m.id AND a.status='hadir'),
          (SELECT COUNT(*) FROM absensi a JOIN jadwal_kuliah j ON j.id=a.jadwal_id WHERE j.mk_id=m.id),
          (SELECT COUNT(*) FROM tugas t WHERE t.mk_id=m.id AND t.status='selesai'),
          (SELECT COUNT(*) FROM tugas t WHERE t.mk_id=m.id AND t.status='belum') FROM mata_kuliah m
          WHERE m.mahasiswa_id=? ON DUPLICATE KEY UPDATE hadir=VALUES(hadir),total_absen=VALUES(total_absen),tugas_selesai=VALUES(tugas_selesai),tugas_belum=VALUES(tugas_belum)",date('Y-m-d'),$uid); break;
      case 'buat_kapsul':
        $judul=trim((string)($f['judul_kapsul'] ?? ''));
        $pesan=trim((string)($f['pesan_kapsul'] ?? ''));
        $buka=parseWaktuLokal($f['buka_kapsul'] ?? null);
        need($judul!=='' && strlen($judul)<=120, 'Judul kapsul wajib diisi (maksimal 120 karakter).');
        need($pesan!=='' && strlen($pesan)<=5000, 'Pesan kapsul wajib diisi (maksimal 5000 karakter).');
        need($buka!==false && $buka>time(), 'Pilih waktu buka di masa depan.');
        run("INSERT INTO kapsul_waktu(mahasiswa_id,judul,pesan,dibuat_epoch,buka_epoch) VALUES(?,?,?,?,?)",
          $uid,$judul,$pesan,time(),$buka);
        $_SESSION['msg']='Time Capsule privat berhasil disimpan.';
        break;
      case 'hapus_kapsul':
        need((bool)all("SELECT id FROM kapsul_waktu WHERE id=? AND mahasiswa_id=?",$id,$uid), 'Kapsul tidak ditemukan.');
        run("DELETE FROM kapsul_waktu WHERE id=? AND mahasiswa_id=?",$id,$uid);
        $_SESSION['msg']='Time Capsule berhasil dihapus.';
        break;
      case 'simpan_pengaturan_inovasi':
        $campusLabel=trim((string)($f['campus_label'] ?? ''));
        $bufferHours=(int)($f['buffer_hours'] ?? 0);
        need(strlen($campusLabel)<=120, 'Label kampus maksimal 120 karakter.');
        need($bufferHours>=1 && $bufferHours<=168, 'Waktu cadangan harus 1 sampai 168 jam.');
        run("INSERT INTO inovasi_pengaturan(mahasiswa_id,campus_mode,campus_label,buffer_hours) VALUES(?,?,?,?)
          ON DUPLICATE KEY UPDATE campus_mode=VALUES(campus_mode),campus_label=VALUES(campus_label),buffer_hours=VALUES(buffer_hours)",
          $uid,isset($f['campus_mode'])?1:0,$campusLabel,$bufferHours);
        $_SESSION['msg']='Preferensi Campus Mode dan Smart Buffer tersimpan.';
        break;
      case 'buat_usulan_pemulihan':
        $taskId=(int)($f['tugas_id'] ?? 0);
        need(milikTugas($taskId,$uid), 'Tugas tidak ditemukan.');
        $overdueTask=all("SELECT t.id,t.deadline_epoch,t.status FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE t.id=? AND m.mahasiswa_id=?",$taskId,$uid)[0] ?? null;
        need((bool)$overdueTask && $overdueTask['status']==='belum' && (int)$overdueTask['deadline_epoch']<time(),
          'Recovery Planner hanya menerima tugas aktif yang terlambat.');
        need(!all("SELECT id FROM usulan_pemulihan WHERE mahasiswa_id=? AND tugas_id=? AND status='diusulkan' LIMIT 1",$uid,$taskId),
          'Tugas ini sudah memiliki usulan yang menunggu keputusan.');
        run("INSERT INTO usulan_pemulihan(mahasiswa_id,tugas_id,deadline_awal,deadline_usulan,dibuat_epoch,status) VALUES(?,?,?,?,?,'diusulkan')",
          $uid,$taskId,$overdueTask['deadline_epoch'],time()+172800,time());
        $_SESSION['msg']='Usulan berhasil disimpan; deadline tugas belum diubah.';
        break;
      case 'buat_rencana_pemulihan':
        $missedTasks=all("SELECT t.id,t.deadline_epoch FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id
          WHERE m.mahasiswa_id=? AND t.status='belum' AND t.deadline_epoch<? ORDER BY t.deadline_epoch LIMIT 7",$uid,time());
        need(count($missedTasks)>=2, 'Rencana beberapa tugas memerlukan sedikitnya dua tugas aktif yang terlambat.');
        $slot=0;
        foreach($missedTasks as $missedTask) {
          if(all("SELECT id FROM usulan_pemulihan WHERE mahasiswa_id=? AND tugas_id=? AND status='diusulkan' LIMIT 1",$uid,$missedTask['id'])) continue;
          $slot++;
          run("INSERT INTO usulan_pemulihan(mahasiswa_id,tugas_id,deadline_awal,deadline_usulan,dibuat_epoch,status) VALUES(?,?,?,?,?,'diusulkan')",
            $uid,$missedTask['id'],$missedTask['deadline_epoch'],time()+($slot*172800),time());
        }
        need($slot>0, 'Semua tugas terlambat terpilih sudah memiliki usulan yang menunggu keputusan.');
        $_SESSION['msg']='Rencana usulan berhasil dibuat untuk '.$slot.' tugas, berjarak dua hari satu sama lain. Belum ada deadline yang diubah.';
        break;
      case 'terapkan_usulan_pemulihan':
        $proposal=all("SELECT r.id,r.tugas_id,r.deadline_awal,r.deadline_usulan,t.deadline_epoch,t.status FROM usulan_pemulihan r
          JOIN tugas t ON t.id=r.tugas_id JOIN mata_kuliah m ON m.id=t.mk_id
          WHERE r.id=? AND r.mahasiswa_id=? AND m.mahasiswa_id=? AND r.status='diusulkan'",$id,$uid,$uid)[0] ?? null;
        need((bool)$proposal, 'Usulan pemulihan tidak ditemukan atau sudah diproses.');
        need($proposal['status']==='belum' && (int)$proposal['deadline_epoch']===(int)$proposal['deadline_awal'],
          'Tugas berubah sejak usulan dibuat. Periksa tugas lalu buat usulan baru.');
        run("UPDATE tugas SET deadline_epoch=? WHERE id=?",$proposal['deadline_usulan'],$proposal['tugas_id']);
        run("DELETE FROM log_pengingat WHERE jenis IN (".JT.") AND ref_id=?",$proposal['tugas_id']);
        run("UPDATE usulan_pemulihan SET status='diterapkan',diterapkan_epoch=? WHERE id=? AND mahasiswa_id=? AND status='diusulkan'",
          time(),$id,$uid);
        $_SESSION['msg']='Perubahan deadline berhasil diterapkan sesuai usulan yang kamu konfirmasi.';
        break;
      case 'tolak_usulan_pemulihan':
        run("UPDATE usulan_pemulihan SET status='ditolak' WHERE id=? AND mahasiswa_id=? AND status='diusulkan'",$id,$uid);
        need((bool)all("SELECT id FROM usulan_pemulihan WHERE id=? AND mahasiswa_id=? AND status='ditolak'",$id,$uid),
          'Usulan pemulihan tidak ditemukan atau sudah diproses.');
        $_SESSION['msg']='Usulan pemulihan berhasil ditolak; deadline tugas tidak berubah.';
        break;
      case 'admin_password':
        need($me['role']==='admin', 'Akses administrator diperlukan.');
        $target=(int)($f['id'] ?? 0);
        need((bool)all("SELECT id FROM mahasiswa WHERE id=? AND role='user'",$target), 'Akun user tidak ditemukan.');
        simpanSandi($target,(string)($_POST['sandi_baru'] ?? ''),(string)($_POST['ulang_sandi'] ?? ''));
        $_SESSION['msg']='Password user berhasil diperbarui.';
        break;
      case 'admin_delete_user':
        need($me['role']==='admin', 'Akses administrator diperlukan.');
        $target=(int)($f['id'] ?? 0);
        $akunTarget=all("SELECT id,foto_profil FROM mahasiswa WHERE id=? AND role='user'",$target)[0] ?? null;
        need((bool)$akunTarget, 'Akun user tidak ditemukan.');
        if($akunTarget['foto_profil']!=='') $avatarDihapus[]=$akunTarget['foto_profil'];
        run("UPDATE tugas_kelompok t JOIN kelompok_belajar k ON k.id=t.kelompok_id
          SET t.ditugaskan_ke=k.pemilik_id WHERE t.ditugaskan_ke=? AND t.status='belum' AND k.pemilik_id<>?",$target,$target);
        run("DELETE FROM log_pengingat WHERE
          (jenis IN ('JADWAL','ABSEN') AND ref_id IN (SELECT j.id FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.mahasiswa_id=?)) OR
          (jenis IN (".JT.") AND ref_id IN (SELECT t.id FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=?)) OR
          (jenis='ALPA' AND ref_id IN (SELECT id FROM mata_kuliah WHERE mahasiswa_id=?)) OR
          (jenis IN ('AGENDA_H1','AGENDA_H2') AND ref_id IN (SELECT id FROM agenda WHERE mahasiswa_id=?))",$target,$target,$target,$target);
        run("DELETE FROM mahasiswa WHERE id=? AND role='user'",$target);
        $_SESSION['msg']='Akun user dan seluruh data kuliahnya berhasil dihapus.';
        break;
      case 'admin_create_account':
        need($me['role']==='admin', 'Akses administrator diperlukan.');
        $nim=trim((string)($f['nim'] ?? '')); $nama=trim((string)($f['nama'] ?? ''));
        $role=(string)($f['role'] ?? ''); $gender=(string)($f['avatar_gender'] ?? '');
        need($nim!=='' && strlen($nim)<=40 && $nama!=='' && strlen($nama)<=150, 'NIM dan nama wajib diisi dengan panjang yang valid.');
        need(in_array($role,['user','admin'],true), 'Peran akun tidak valid.');
        need(in_array($gender,['laki-laki','perempuan'],true), 'Pilihan avatar tidak valid.');
        need(!all("SELECT id FROM mahasiswa WHERE nim=? OR email=? OR whatsapp=? LIMIT 1",$nim,$nim,$nim), 'NIM/nama akun tersebut sudah terdaftar.');
        $pw=(string)($_POST['sandi_baru'] ?? ''); $ulang=(string)($_POST['ulang_sandi'] ?? '');
        need(preg_match('/^[\x20-\x7e]{8,64}$/D',$pw), 'Kata sandi harus 8-64 karakter (huruf, angka, simbol biasa).');
        need($pw===$ulang, 'Ulangan kata sandi tidak sama.');
        $akunBaru=(int)nextId('mahasiswa');
        run("INSERT INTO mahasiswa(id,nim,nama,role,avatar_gender) VALUES(?,?,?,?,?)",$akunBaru,$nim,$nama,$role,$gender);
        run("INSERT IGNORE INTO pengaturan(mahasiswa_id) VALUES(?)",$akunBaru);
        simpanSandi($akunBaru,$pw,$ulang);
        $_SESSION['msg']='Akun '.($role==='admin'?'admin':'user').' berhasil dibuat.';
        break;
      case 'profil':
        $nama=trim((string)($f['nama'] ?? '')); $gender=(string)($f['avatar_gender'] ?? '');
        need($nama!=='' && strlen($nama)<=150, 'Nama wajib diisi (maksimal 150 karakter).');
        need(in_array($gender,['laki-laki','perempuan'],true), 'Pilihan avatar tidak valid.');
        $fotoLama=(string)($me['foto_profil'] ?? '');
        $fotoBaru=uploadAvatar();
        $hapusFoto=isset($f['hapus_foto']) && $f['hapus_foto']==='1';
        $fotoTersimpan=$fotoBaru ?? ($hapusFoto?'':$fotoLama);
        run("UPDATE mahasiswa SET nama=?,avatar_gender=?,foto_profil=? WHERE id=?",$nama,$gender,$fotoTersimpan,$uid);
        $_SESSION['msg']='Profil akun berhasil diperbarui.';
        break;
      case 'atur':
        run("UPDATE pengaturan SET menit_kuliah=?,jam_tugas=?,jam_kritis=?,ambang_alpa=?,aktif=? WHERE mahasiswa_id=?",
          max(5,min(180,(int)$f['menit'])),max(1,min(168,(int)$f['jam'])),max(1,min(48,(int)$f['kritis'])),max(1,min(10,(int)$f['alpa'])),isset($f['aktif'])?1:0,$uid); break;
    }
    $db->commit();
    if($fotoTersimpan!==null && $fotoLama!==null && $fotoLama!==$fotoTersimpan) hapusAvatarFile($fotoLama);
    foreach($avatarDihapus as $avatar) hapusAvatarFile($avatar);
    if(!isset($_SESSION['msg'])) $_SESSION['msg']='Tersimpan.';
  } catch (InvalidArgumentException $ex) { $db->rollback(); $_SESSION['msg']=$ex->getMessage(); }
    catch (mysqli_sql_exception $ex) { $db->rollback(); if($fotoBaru!==null) hapusAvatarFile($fotoBaru); $_SESSION['msg']='Gagal menyimpan: '.$ex->getMessage(); }
    catch (RuntimeException $ex) { $db->rollback(); if($fotoBaru!==null) hapusAvatarFile($fotoBaru); $_SESSION['msg']=$ex->getMessage(); }
  header('Location: '.($aksi==='simpan_fokus'?'?p=fokus&istirahat=1':'?p='.urlencode($page))); exit;
}

$set = all("SELECT * FROM pengaturan WHERE mahasiswa_id=?",$uid)[0] ?? ['menit_kuliah'=>30,'jam_tugas'=>24,'jam_kritis'=>3,'ambang_alpa'=>3,'aktif'=>1];
$mk = $me ? all("SELECT * FROM mata_kuliah WHERE mahasiswa_id=? ORDER BY nama",$uid) : [];
run("CREATE TABLE IF NOT EXISTS meta_web (k VARCHAR(30) PRIMARY KEY) ENGINE=InnoDB");

// KRS semester 20261 dari empat kartu rencana studi yang diberikan.
// Baris: [kode suffix, mata kuliah, dosen, hari (1=Senin), mulai, selesai, ruang].
function krsKelasData() { return [
  'A' => [
    ['01-101','Pengenalan Informatika','Hasnatul Hidayah, S.Kom., M.Kom.',3,'14:20','16:00','R.4.01'],
    ['01-102','Dasar Pemrograman','Mohamad Irfan ST., M.Kom., Ph.D',5,'07:00','09:30','R.4.01'],
    ['01-104','Kalkulus I','Dr. Esih Sukaesih',2,'09:30','12:00','R.4.01'],
    ['02-104','PAI Integratif','Wahyu Hidayat S.H., M.Ag.',1,'16:20','18:00','Gedung R.3.9'],
    ['02-107','Fiqih dalam Kajian Sains dan Teknologi','Dr. H. Ali Khosim M.Ag',5,'14:20','16:00','Gedung R.3.9'],
    ['02-110','Arabic for Scientific Sources','Dede Sutisna M.Pd.I.',2,'14:20','16:00','Gedung R.3.9'],
    ['02-111','English for Science and Technology','M. Hum Teddy Yusuf S.Pd., M.Hum',4,'12:40','14:20','Gedung R.3.9'],
    ['02-115','Computational Thinking','Yogi Saputra, S.T., M.Kom.',4,'09:30','12:00','R.4.11'],
    ['03-101','Olah Raga','Alvin Yanuar Rahman M.Or.',3,'08:40','10:20','Gedung R.3.9'],
  ],
  'B' => [
    ['01-101','Pengenalan Informatika','Hasnatul Hidayah, S.Kom., M.Kom.',3,'16:20','18:00','R.4.01'],
    ['01-102','Dasar Pemrograman','Mohamad Irfan ST., M.Kom., Ph.D',3,'07:00','09:30','R.4.12'],
    ['01-104','Kalkulus I','Dr. Esih Sukaesih',2,'07:00','09:30','R.4.01'],
    ['02-104','PAI Integratif','Wahyu Hidayat S.H., M.Ag.',4,'14:20','16:00','Gedung R.3.9'],
    ['02-107','Fiqih dalam Kajian Sains dan Teknologi','Dr. H. Ali Khosim M.Ag',5,'12:40','14:20','Gedung R.3.9'],
    ['02-110','Arabic for Scientific Sources','Dede Sutisna M.Pd.I.',2,'10:20','12:00','Gedung R.3.9'],
    ['02-111','English for Science and Technology','M. Hum Teddy Yusuf S.Pd., M.Hum',4,'10:20','12:00','Gedung R.3.9'],
    ['02-115','Computational Thinking','Yogi Saputra, S.T., M.Kom.',5,'09:30','12:00','R.4.12'],
    ['03-101','Olah Raga','Alvin Yanuar Rahman M.Or.',1,'12:40','14:20','Gedung R.3.9'],
  ],
  'C' => [
    ['01-101','Pengenalan Informatika','Hasnatul Hidayah, S.Kom., M.Kom.',3,'12:40','14:20','R.4.01'],
    ['01-102','Dasar Pemrograman','Rifqi Syamsul Fuadi S.T., M.Kom.',5,'09:30','12:00','R.4.01'],
    ['01-104','Kalkulus I','Elvi Syukrina Erianto S.Pd., M.Si',3,'15:30','18:00','R.4.11'],
    ['02-104','PAI Integratif','Wahyu Hidayat S.H., M.Ag.',4,'16:20','18:00','R.4.11'],
    ['02-107','Fiqih dalam Kajian Sains dan Teknologi','Dr. H. Ali Khosim M.Ag',1,'16:20','18:00','R.4.11'],
    ['02-110','Arabic for Scientific Sources','Dede Sutisna M.Pd.I.',2,'16:20','18:00','Gedung R.3.9'],
    ['02-111','English for Science and Technology','M. Hum Teddy Yusuf S.Pd., M.Hum',2,'08:40','10:20','R.4.11'],
    ['02-115','Computational Thinking','Yogi Saputra, S.T., M.Kom.',5,'07:00','09:30','R.4.12'],
    ['03-101','Olah Raga','Alvin Yanuar Rahman M.Or.',1,'14:20','16:00','Gedung R.3.9'],
  ],
  'D' => [
    ['01-101','Pengenalan Informatika','Hasnatul Hidayah, S.Kom., M.Kom.',4,'10:20','12:00','R.4.09'],
    ['01-102','Dasar Pemrograman','Mohamad Irfan ST., M.Kom., Ph.D',3,'09:30','12:00','R.4.12'],
    ['01-104','Kalkulus I','Elvi Syukrina Erianto S.Pd., M.Si',2,'15:30','18:00','R.4.11'],
    ['02-104','PAI Integratif','Wahyu Hidayat S.H., M.Ag.',5,'07:00','08:40','R.4.10'],
    ['02-107','Fiqih dalam Kajian Sains dan Teknologi','Dr. H. Ali Khosim M.Ag',5,'16:20','18:00','R.4.01'],
    ['02-110','Arabic for Scientific Sources','Dede Sutisna M.Pd.I.',2,'12:40','14:20','Gedung R.3.9'],
    ['02-111','English for Science and Technology','M. Hum Teddy Yusuf S.Pd., M.Hum',1,'10:20','12:00','R.4.10'],
    ['02-115','Computational Thinking','Yogi Saputra, S.T., M.Kom.',4,'07:00','09:30','R.4.11'],
    ['03-101','Olah Raga','Alvin Yanuar Rahman M.Or.',3,'07:00','08:40','Gedung R.3.9'],
  ],
]; }
function tagJadwalKrsLama() {
  global $uid;
  foreach(krsKelasData()['B'] as [$suffix,$nama,$dosen,$hari,$mulai,$selesai,$ruang]) {
    $kode="20261-705-201004-705-$suffix-B";
    $mk=all("SELECT id FROM mata_kuliah WHERE mahasiswa_id=? AND (kode=? OR nama=?)",$uid,$kode,$nama)[0] ?? null;
    if(!$mk) continue;
    if(all("SELECT id FROM jadwal_kuliah WHERE mk_id=? AND krs_kelas IS NOT NULL LIMIT 1",$mk['id'])) continue;
    $lama=all("SELECT id FROM jadwal_kuliah WHERE mk_id=? AND hari=? AND jam_mulai=? AND jam_selesai=? AND ruangan=? AND krs_kelas IS NULL ORDER BY id LIMIT 1",
      $mk['id'],$hari,$mulai.':00',$selesai.':00',$ruang)[0] ?? null;
    if($lama) run("UPDATE jadwal_kuliah SET krs_kelas='B' WHERE id=? AND krs_kelas IS NULL",$lama['id']);
  }
}
function muatMatkul($kelas=null) {
  global $uid;
  if($kelas===null) $kelas=all("SELECT kelas_krs FROM mahasiswa WHERE id=?",$uid)[0]['kelas_krs'] ?? 'B';
  $kelas=strtoupper((string)$kelas);
  need(isset(krsKelasData()[$kelas]), 'Pilih kelas KRS A, B, C, atau D.');
  tagJadwalKrsLama();
  foreach(krsKelasData()[$kelas] as [$suffix,$nama,$dosen,$hari,$mulai,$selesai,$ruang]) {
    $kode="20261-705-201004-705-$suffix-$kelas";
    $ada=all("SELECT id FROM mata_kuliah WHERE mahasiswa_id=? AND (kode=? OR nama=?)",$uid,$kode,$nama)[0] ?? null;
    if($ada) {
      $id=$ada['id'];
      run("UPDATE mata_kuliah SET kode=?,dosen=? WHERE id=? AND mahasiswa_id=?",$kode,$dosen,$id,$uid);
    } else {
      $id=nextId('mata_kuliah');
      run("INSERT INTO mata_kuliah(id,mahasiswa_id,kode,nama,dosen) VALUES(?,?,?,?,?)",$id,$uid,$kode,$nama,$dosen);
    }
    $jadwalKrs=all("SELECT id FROM jadwal_kuliah WHERE mk_id=? AND krs_kelas IS NOT NULL ORDER BY id LIMIT 1",$id)[0] ?? null;
    if($jadwalKrs) {
      run("UPDATE jadwal_kuliah SET hari=?,jam_mulai=?,jam_selesai=?,ruangan=?,krs_kelas=? WHERE id=? AND mk_id=?",
        $hari,$mulai.':00',$selesai.':00',$ruang,$kelas,$jadwalKrs['id'],$id);
    } else {
      run("INSERT INTO jadwal_kuliah(id,mk_id,hari,jam_mulai,jam_selesai,ruangan,krs_kelas) VALUES(?,?,?,?,?,?,?)",
        nextId('jadwal_kuliah'),$id,$hari,$mulai.':00',$selesai.':00',$ruang,$kelas);
    }
  }
  $kodeTilawah='20261-705-20100470503011-A';
  $tilawah=all("SELECT id FROM mata_kuliah WHERE mahasiswa_id=? AND (kode=? OR nama=?)",$uid,$kodeTilawah,'Praktek Tilawah')[0] ?? null;
  if($tilawah) run("UPDATE mata_kuliah SET kode=? WHERE id=? AND mahasiswa_id=?",$kodeTilawah,$tilawah['id'],$uid);
  else run("INSERT INTO mata_kuliah(id,mahasiswa_id,kode,nama,dosen) VALUES(?,?,?,?,?)",
    nextId('mata_kuliah'),$uid,$kodeTilawah,'Praktek Tilawah','');
}
if($me && $me['role']==='user' && !all("SELECT k FROM meta_web WHERE k=?","krs_20261_".$uid)) {
  muatMatkul($me['kelas_krs'] ?? 'B'); run("INSERT IGNORE INTO meta_web VALUES(?)","krs_20261_".$uid);
  $mk = all("SELECT * FROM mata_kuliah WHERE mahasiswa_id=? ORDER BY nama",$uid);
}

function rekap() {
  global $uid;
  $a="(SELECT COUNT(*) FROM absensi a JOIN jadwal_kuliah j ON j.id=a.jadwal_id WHERE j.mk_id=m.id";
  $t="(SELECT COUNT(*) FROM tugas t WHERE t.mk_id=m.id AND "; $now=time();
  $r=all("SELECT m.id,m.kode,m.nama,$a AND a.status='hadir') hadir,$a) total,$a AND a.status='alpa') alpa,
    {$t}status='belum' AND deadline_epoch>=$now) aktif,{$t}status='belum' AND deadline_epoch<$now) lewat,{$t}status='selesai') selesai
    FROM mata_kuliah m WHERE m.mahasiswa_id=? ORDER BY m.nama",$uid);
  foreach ($r as &$x) {
    $x['sisa']=(int)(PERTEMUAN*0.25)-($x['total']-$x['hadir']);
    $x['risiko']=($x['sisa']<=0||$x['lewat']>0)?'Tinggi':(($x['sisa']==1||$x['aktif']>=3)?'Sedang':'Aman');
  }
  return $r;
}

if (isset($_GET['csv'])) {
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename=laporan_'.date('Y-m-d').'.csv');
  $o=fopen('php://output','w'); fwrite($o,"\xEF\xBB\xBFsep=;\n");
  fputcsv($o,['Kode','Mata Kuliah','Hadir','Total','Sisa Jatah','Tugas Aktif','Terlambat','Selesai','Risiko'],';','"','');
  foreach (rekap() as $x) fputcsv($o,[$x['kode'],$x['nama'],$x['hadir'],$x['total'],$x['sisa'],$x['aktif'],$x['lewat'],$x['selesai'],$x['risiko']],';','"','');
  exit;
}

$chatbotTersedia=is_file(__DIR__.'/chatbot.php');
if($chatbotTersedia) require __DIR__.'/chatbot.php';
if (isset($_GET['chat']) && $_SERVER['REQUEST_METHOD']==='POST' && in_array($me['role'],['user','admin'],true)) {
  if($chatbotTersedia) chatbotTangani();
  http_response_code(503); exit('Asisten AI belum tersedia pada instalasi ini.');
}

function form($aksi,$isi,$tombol,$class='baris') {
  return "<form method=post class='$class'><input type=hidden name=t value='{$_SESSION['t']}'><input type=hidden name=aksi value=$aksi>$isi<button>$tombol</button></form>";
}
function avatarMarkup($gender,$photo,$class='avatar') {
  $gender=in_array($gender,['laki-laki','perempuan'],true)?$gender:'laki-laki';
  $class=trim($class.' avatar');
  if(preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i',(string)$photo) && is_file(__DIR__.'/uploads/avatars/'.$photo))
    return '<img class="'.e($class).'" src="?avatar='.e(rawurlencode($photo)).'" alt="Foto profil">';
  $svg=$gender==='perempuan'
    ? '<path d="M11 30c0-13 8-22 21-22s21 9 21 22v18H11z" fill="#24334a"/><path d="M18 29c0-9 5-15 14-15s14 6 14 15v11c0 9-6 15-14 15s-14-6-14-15z" fill="#e9b99b"/><path d="M17 29c1-11 7-17 16-17 8 0 14 5 16 15-5-1-10-5-13-9-4 5-11 9-19 11zM18 38c-1 8-1 14 0 19l-7 7h42l-7-7c1-6 1-12 0-19-2 9-6 13-14 13s-12-4-14-13z" fill="#24334a"/><path d="M12 64c2-9 8-13 14-15l6 7 6-7c7 2 12 6 14 15z" fill="#c56c74"/>'
    : '<path d="M11 30c0-14 8-22 21-22s21 8 21 22v12H11z" fill="#26354a"/><path d="M18 29c0-9 5-15 14-15s14 6 14 15v11c0 9-6 15-14 15s-14-6-14-15z" fill="#e9b99b"/><path d="M17 28c1-12 7-17 16-17 8 0 14 5 15 16-6-1-12-5-16-9-4 5-9 8-15 10z" fill="#26354a"/><path d="M12 64c2-9 8-13 14-15l6 7 6-7c7 2 12 6 14 15z" fill="#477c69"/>';
  return '<span class="'.e($class).' avatar-default" role="img" aria-label="Avatar '.e($gender).'"><svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="32" fill="#d9e8d9"/>'.$svg.'</svg></span>';
}
function uploadAvatar() {
  if(!isset($_FILES['foto_profil'])) return null;
  $f=$_FILES['foto_profil'];
  need(is_array($f) && isset($f['error'],$f['tmp_name'],$f['size']) &&
    is_int($f['error']) && is_string($f['tmp_name']) && is_int($f['size']), 'Data foto tidak valid.');
  if($f['error']===UPLOAD_ERR_NO_FILE) return null;
  need($f['error']===UPLOAD_ERR_OK, 'Unggah foto gagal. Pastikan ukuran foto maksimal 3 MB.');
  need(is_uploaded_file($f['tmp_name']) && $f['size']>0 && $f['size']<=3*1024*1024, 'Foto harus berukuran maksimal 3 MB.');
  $info=@getimagesize($f['tmp_name']);
  need($info!==false && $info[0]<=5000 && $info[1]<=5000 && $info[0]*$info[1]<=16000000, 'File harus berupa foto JPG, PNG, atau WebP dengan dimensi yang wajar.');
  $types=[IMAGETYPE_JPEG=>['jpg','image/jpeg'],IMAGETYPE_PNG=>['png','image/png']];
  if(defined('IMAGETYPE_WEBP')) $types[IMAGETYPE_WEBP]=['webp','image/webp'];
  need(isset($types[$info[2]]) && class_exists('finfo'), 'Format foto yang didukung: JPG, PNG, dan WebP.');
  $finfo=new finfo(FILEINFO_MIME_TYPE);
  need($finfo->file($f['tmp_name'])===$types[$info[2]][1], 'Isi file foto tidak sesuai dengan formatnya.');
  $folder=__DIR__.'/uploads/avatars';
  if(!is_dir($folder) && !mkdir($folder,0750,true) && !is_dir($folder))
    throw new RuntimeException('Folder penyimpanan foto tidak dapat dibuat.');
  $name=bin2hex(random_bytes(16)).'.'.$types[$info[2]][0];
  if(!move_uploaded_file($f['tmp_name'],$folder.'/'.$name))
    throw new RuntimeException('Foto tidak dapat disimpan. Periksa izin folder uploads.');
  return $name;
}
function hapusAvatarFile($name) {
  if(!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i',(string)$name)) return;
  $path=__DIR__.'/uploads/avatars/'.$name;
  if(is_file($path) && !unlink($path)) error_log('Tidak dapat menghapus foto profil: '.$path);
}
function hapus($aksi,$id) { return str_replace('<form ','<form onsubmit="return confirm(\'Hapus data ini beserta turunannya?\')" ',form($aksi,"<input type=hidden name=id value=$id>",'Hapus','aksi hapus')); }
function lipat($judul,$isi) { return "<details class=tambah><summary>+ $judul</summary>$isi</details>"; }
function table($head,$rows,$kosong) {
  if(!$rows) return "<p class=kosong>$kosong</p>";
  $h='<div class=gulir><table><tr><th>'.implode('<th>',$head).'</tr>';
  foreach($rows as $r) $h.='<tr><td>'.implode('<td>',$r).'</tr>';
  return $h.'</table></div>';
}
function svgTren($id,$judul,$seri,$satuan) {
  $valid=array_values(array_filter($seri,fn($t)=>$t['value']!==null));
  $html='<section class=trend-card><h3>'.e($judul).'</h3>';
  if(!$valid) return $html.'<p class=kosong>Belum ada data untuk periode ini.</p></section>';
  $maks=$satuan==='%'?100:max(1,(float)max(array_column($valid,'value'))*1.15);
  $lebar=720; $tinggi=230; $kiri=48; $kanan=12; $atas=16; $bawah=34;
  $plotW=$lebar-$kiri-$kanan; $plotH=$tinggi-$atas-$bawah;
  $langkah=count($seri)>1?$plotW/(count($seri)-1):0; $jalur=''; $mulaiSegmen=false; $titik=''; $labelX='';
  foreach($seri as $i=>$t) {
    $x=$kiri+$langkah*$i;
    if($i===0||$i===count($seri)-1||($i%7===0&&$i<count($seri)-2))
      $labelX.='<text x="'.number_format($x,1,'.','').'" y="'.($tinggi-8).'" text-anchor="middle">'.e($t['label']).'</text>';
    if($t['value']===null) { $mulaiSegmen=false; continue; }
    $y=$atas+$plotH-(float)$t['value']/$maks*$plotH;
    $jalur.=($mulaiSegmen?' L':'M').number_format($x,1,'.',' ').' '.number_format($y,1,'.',' ');
    $mulaiSegmen=true;
    $teks=number_format((float)$t['value'],0,',','.').($satuan==='%'?'%':($satuan==='menit'?' menit':' tugas'));
    $titik.='<circle cx="'.number_format($x,1,'.','').'" cy="'.number_format($y,1,'.','').'" r=3><title>'.e($t['label']).': '.e($teks).'</title></circle>';
  }
  $grid='';
  for($i=0;$i<=4;$i++) {
    $rasio=$i/4; $y=$atas+$plotH*(1-$rasio); $angka=$maks*$rasio;
    $teks=number_format($angka,0,',','.').($satuan==='%'?'%':($satuan==='menit'?'m':''));
    $grid.='<line x1="'.$kiri.'" y1="'.number_format($y,1,'.','').'" x2="'.($lebar-$kanan).'" y2="'.number_format($y,1,'.','').'" class=trend-gridline />';
    $grid.='<text x="'.($kiri-8).'" y="'.number_format($y+3,1,'.','').'" text-anchor=end>'.e($teks).'</text>';
  }
  $html.='<svg class=trend-svg viewBox="0 0 '.$lebar.' '.$tinggi.'" role=img aria-labelledby="'.e($id).'-title"><title id="'.e($id).'-title">'.e($judul).'</title>'.$grid.
    '<path class=trend-line d="'.e($jalur).'"/>'.$titik.$labelX.'</svg></section>';
  return $html;
}
function pilihMk() { global $mk; $o=''; foreach($mk as $m) $o.="<option value={$m['id']}>".e($m['nama']); return "<label>Mata kuliah<select name=mk required>$o</select></label>"; }
function input($label,$name,$type='text',$val='',$req=true) { return "<label>$label<input name=$name type=$type value='".e($val)."'".($req?' required':'')."></label>"; }

// ---------------- Prioritas tugas (rumus sama dengan main.cpp, namespace pri)
// Skor fokus = urgensi deadline (10-100) + bobot prioritas (rendah 0, sedang 15, tinggi 30).
function urgensi($d) { $s=$d-time(); return $s<0?100:($s<=10800?90:($s<=86400?70:($s<=259200?50:($s<=604800?30:10)))); }
function skorTugas($d,$p) { return urgensi((int)$d)+([1=>0,2=>15,3=>30][(int)$p] ?? 15); }
function saranSkor($s) { return $s>=100?'Kerjakan sekarang':($s>=70?'Hari ini / besok':($s>=40?'Minggu ini':'Santai')); }
function faktorPr($p) { return [1=>0.5,2=>1,3=>2][(int)$p] ?? 1; }  // jendela pengingat: rendah 0,5x, sedang 1x, tinggi 2x
function badgePr($p) { $p=in_array((int)$p,[1,2,3],true)?(int)$p:2; return "<span class='pr pr$p'>".[1=>'Rendah',2=>'Sedang',3=>'Tinggi'][$p].'</span>'; }
function fokusTugas($n) {
  global $uid;
  $r=array_map(fn($x)=>$x+['skor'=>skorTugas($x['deadline_epoch'],$x['prioritas'])], all("SELECT t.*,m.nama FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.status='belum'",$uid));
  usort($r,fn($a,$b)=>[$b['skor'],$a['deadline_epoch']]<=>[$a['skor'],$b['deadline_epoch']]);
  return array_slice($r,0,$n);
}

// Simpan notifikasi yang sedang aktif sekali saja agar riwayat tetap rapi.
function pengingat() {
  global $set,$uid; if(!$set['aktif']) return [];
  $out=[];
  $tambah=static function($key,$text) use (&$out) { $out[]=['key'=>$key,'text'=>$text]; };
  $now=time(); $tanggal=date('Y-m-d'); $menit=date('G')*60+date('i');
  foreach(all("SELECT j.id,m.nama,j.ruangan,HOUR(jam_mulai)*60+MINUTE(jam_mulai) a,HOUR(jam_selesai)*60+MINUTE(jam_selesai) b,s.status FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id LEFT JOIN absensi s ON s.jadwal_id=j.id AND s.tanggal=? WHERE m.mahasiswa_id=? AND j.hari=?",date('Y-m-d'),$uid,date('N')) as $j) {
    if($j['a']>=$menit && $j['a']-$menit<=$set['menit_kuliah']) $tambah('jadwal-'.$j['id'].'-'.$tanggal,"{$j['nama']} mulai ".($j['a']-$menit)." menit lagi di {$j['ruangan']}");
    if(!$j['status'] && $menit>=$j['a'] && $menit<=$j['b']) $tambah('absen-'.$j['id'].'-'.$tanggal,"Kamu belum absen untuk {$j['nama']}");
  }
  foreach(all("SELECT t.id,t.judul,t.deadline_epoch d,t.prioritas FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.status='belum' ORDER BY d",$uid) as $t) {
    $s=$t['d']-$now;
    if($s<0 && $s>=-259200) $tambah('lewat-'.$t['id'].'-'.$tanggal,"Tugas terlambat: {$t['judul']}");
    elseif($s>=0) {
      $jenis=$s<=86400?'H-1':($s<=259200 && $s>172800?'H-3':($s<=604800 && $s>518400?'H-7':''));
      if($jenis!=='') $tambah('tugas-'.$t['id'].'-'.$jenis.'-'.$t['d'],"Pengingat $jenis: {$t['judul']} (".date('d/m H:i',$t['d']).')'.($t['prioritas']==3?' [prioritas tinggi]':''));
      elseif($s<=$set['jam_tugas']*3600*faktorPr($t['prioritas']))
        $tambah('dekat-'.$t['id'].'-'.$t['d'],'Deadline mendekat: '.$t['judul'].' ('.date('d/m H:i',$t['d']).')'.($t['prioritas']==3?' [prioritas tinggi]':''));
      if($s<=$set['jam_kritis']*3600) $tambah('kritis-'.$t['id'].'-'.$t['d'],'Segera berakhir: '.$t['judul'].' ('.date('d/m H:i',$t['d']).')');
    }
  }
  foreach(all("SELECT t.id,t.judul,t.deadline_epoch d,k.nama kelompok,m.nama anggota
      FROM tugas_kelompok t JOIN kelompok_belajar k ON k.id=t.kelompok_id
      JOIN anggota_kelompok a ON a.kelompok_id=k.id AND a.mahasiswa_id=?
      JOIN mahasiswa m ON m.id=t.ditugaskan_ke
      WHERE t.status='belum' ORDER BY t.deadline_epoch",$uid) as $t) {
    $s=(int)$t['d']-$now;
    $konteks="{$t['judul']} · {$t['kelompok']} (ditugaskan kepada {$t['anggota']})";
    if($s<0 && $s>=-259200) $tambah('kelompok-lewat-'.$t['id'].'-'.$tanggal,"Tugas kelompok terlambat: $konteks");
    elseif($s>=0) {
      $jenis=$s<=86400?'H-1':($s<=259200 && $s>172800?'H-3':($s<=604800 && $s>518400?'H-7':''));
      if($jenis!=='') $tambah('kelompok-'.$t['id'].'-'.$jenis.'-'.$t['d'],"Pengingat $jenis tugas kelompok: $konteks (".date('d/m H:i',$t['d']).')');
      elseif($s<=$set['jam_tugas']*3600) $tambah('kelompok-dekat-'.$t['id'].'-'.$t['d'],"Deadline tugas kelompok mendekat: $konteks (".date('d/m H:i',$t['d']).')');
      if($s<=$set['jam_kritis']*3600) $tambah('kelompok-kritis-'.$t['id'].'-'.$t['d'],"Segera kumpulkan tugas kelompok: $konteks (".date('d/m H:i',$t['d']).')');
    }
  }
  foreach(rekap() as $x) if($x['alpa']>=$set['ambang_alpa']) $tambah('alpa-'.$x['id'].'-'.$x['alpa'],"Alpa di {$x['nama']} sudah {$x['alpa']} kali");
  $out=array_merge($out,pengingatKalender());
  foreach($out as $item) {
    $key=$item['key'];
    $kategori=(strpos($key,'kelompok-')===0)?'kelompok':
      ((strpos($key,'tugas-')===0||strpos($key,'lewat-')===0||strpos($key,'dekat-')===0||strpos($key,'kritis-')===0)?'deadline':
      ((strpos($key,'jadwal-')===0||strpos($key,'agenda-')===0)?'belajar':'akademik'));
    run("INSERT IGNORE INTO riwayat_notifikasi(mahasiswa_id,kunci,kategori,pesan,dibuat_epoch) VALUES(?,?,?,?,?)",
      $uid,$key,$kategori,$item['text'],$now);
  }
  return $out;
}
$pengingatAktif=pengingat();
$notifBelumDibaca=(int)(all("SELECT COUNT(*) jumlah FROM riwayat_notifikasi WHERE mahasiswa_id=? AND dibaca_epoch IS NULL",$uid)[0]['jumlah'] ?? 0);
?>
<!doctype html><html lang=id><head><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><meta name="theme-color" content="#08110f"><title>Taskora · UIN SGD Bandung</title>
<link rel="icon" type="image/png" href="taskora-mark.png">
<link rel="apple-touch-icon" href="taskora-mark.png">
<meta name="theme-color" content="#0a0a0a">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--bg:#f3f7fb;--card:#fff;--ink:#142638;--muted:#5b6c7e;--blue:#0f6aa8;--tint:#e5f1fa;--green:#84c341;--gold:#fff0b8;--red:#b42f27;--line:#dbe5ee;--on:#fff;color-scheme:light}
@media(prefers-color-scheme:dark){:root{--bg:#0c1520;--card:#142130;--ink:#e8f0f8;--muted:#9db0c3;--blue:#62b6ee;--tint:#1b3449;--gold:#5c4a0c;--red:#ff9288;--line:#26394c;--on:#07121c;color-scheme:dark}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.55 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
a{color:var(--blue)}h1{font-size:1.9rem;line-height:1.2;margin:0 0 4px}h2{font-size:1.15rem;margin:30px 0 10px}small,.kosong{color:var(--muted)}
aside{position:fixed;inset:0 auto 0 0;width:220px;background:var(--card);border-right:1px solid var(--line);padding:18px 14px;overflow-y:auto}
aside img{display:block;width:112px;margin:0 auto 20px;background:#fff;padding:8px;border-radius:12px}
nav{display:grid;gap:4px}nav a{padding:10px 14px;border-radius:10px;color:var(--ink);text-decoration:none;white-space:nowrap}nav a:hover{background:var(--tint)}nav a.on{background:var(--blue);color:var(--on);font-weight:600}
main{margin-left:220px;padding:28px clamp(16px,4vw,48px) 60px;max-width:1300px}
header{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:end;gap:12px;padding-bottom:18px;border-bottom:3px solid var(--green)}
.ingat,.pesan{padding:11px 16px;margin:10px 0;border-radius:10px;font-weight:600}.ingat{background:var(--gold)}.pesan{background:var(--tint)}.salah{color:var(--red)}
.kartu{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;margin:16px 0}.kartu>*{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:16px}.kartu strong{display:block;font-size:2.1rem;color:var(--blue)}.kartu h3{margin:0 0 4px;font-size:1.05rem}
.bar{height:8px;border-radius:8px;background:var(--tint);overflow:hidden;margin:6px 0}.bar i{display:block;height:100%;background:var(--green)}
.gulir{overflow-x:auto;border:1px solid var(--line);border-radius:14px;background:var(--card)}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px 14px;border-bottom:1px solid var(--line);vertical-align:middle}th{color:var(--muted);font-size:.85rem}tr:last-child td{border:0}tr:hover td{background:var(--tint)}
.kosong{border:1px dashed var(--line);border-radius:14px;padding:24px;text-align:center}
details.tambah{margin-top:18px}summary{cursor:pointer;font-weight:600;color:var(--blue)}
.baris{display:flex;flex-wrap:wrap;gap:12px;align-items:end;background:var(--card);border:1px solid var(--line);padding:16px;border-radius:14px;margin-top:10px}.baris label{flex:1 1 170px}label{display:grid;gap:4px;font-size:.85rem;color:var(--muted)}
input,select,button{font:inherit;color:var(--ink);background:var(--card);border:1px solid var(--line);border-radius:9px;padding:8px 12px;min-width:0}input[type=checkbox]{justify-self:start;width:22px;height:22px}
button{background:var(--blue);border-color:var(--blue);color:var(--on);font-weight:600;cursor:pointer}button:hover{filter:brightness(1.1)}:focus-visible{outline:3px solid var(--green);outline-offset:2px}
.aksi{display:inline-flex;flex-wrap:wrap;gap:6px;margin:3px}.hapus button{background:none;border-color:transparent;color:var(--red)}.pilih button{background:none;color:var(--ink);border-color:var(--line);text-transform:capitalize}.pilih button.on{background:var(--blue);color:var(--on)}
.Tinggi,.Sedang,.Aman{display:inline-block;padding:3px 10px;border-radius:99px;font-weight:600;font-size:.85rem;border:1px solid currentColor}.Tinggi{color:var(--red)}.Sedang{background:var(--gold)}
.minggu{display:grid;grid-template-columns:repeat(7,minmax(115px,1fr));gap:8px;overflow-x:auto}.minggu>div{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:10px;min-height:90px;font-size:.85rem}.minggu .kini{border:2px solid var(--blue)}.minggu p{background:var(--tint);border-radius:8px;padding:6px}
@media(max-width:760px){aside{position:sticky;inset:0 0 auto;z-index:5;width:auto;padding:8px;border:0;border-bottom:1px solid var(--line)}aside img{display:none}nav{display:flex;overflow-x:auto}main{margin:0;padding:18px 14px}}
nav svg{width:19px;height:19px;margin-right:10px;vertical-align:-4px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
header>div{margin-right:auto}#tema{background:none;color:var(--ink);border-color:var(--line)}
.utama{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;margin-top:18px}.utama section{background:#0f4f7d;color:#fff;border-radius:18px;padding:20px 22px;border-bottom:6px solid var(--green)}.utama h2{margin:6px 0;font-size:1.4rem}.utama p{margin:0 0 8px}.utama a{color:#fff}.utama span{opacity:.85}.utama b{font-size:1.5rem;font-variant-numeric:tabular-nums}
[hidden]{display:none!important}.saring{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}.saring input{flex:1 1 200px}.saring button{background:var(--card);color:var(--ink);border-color:var(--line);border-radius:99px}.saring button.on{background:var(--blue);color:var(--on)}
.pesan{position:fixed;right:16px;bottom:16px;z-index:9;box-shadow:0 6px 24px #0004;border-left:5px solid var(--green)}
:root[data-theme=light]{--bg:#f3f7fb;--card:#fff;--ink:#142638;--muted:#5b6c7e;--blue:#0f6aa8;--tint:#e5f1fa;--gold:#fff0b8;--red:#b42f27;--line:#dbe5ee;--on:#fff;color-scheme:light}
:root[data-theme=dark]{--bg:#0c1520;--card:#142130;--ink:#e8f0f8;--muted:#9db0c3;--blue:#62b6ee;--tint:#1b3449;--gold:#5c4a0c;--red:#ff9288;--line:#26394c;--on:#07121c;color-scheme:dark}
@media(max-width:760px){aside{position:fixed;inset:auto 0 0;border-top:1px solid var(--line);border-bottom:0;padding:6px}nav a{padding:6px 10px;font-size:.75rem;text-align:center}nav svg{display:block;margin:0 auto 2px}main{padding-bottom:100px}.pesan{bottom:84px}
table,tbody,tr,td{display:block}tr:first-child{display:none}tr{border-bottom:6px solid var(--bg);padding:6px 0}td{border:0;padding:5px 14px}td[data-l]:not([data-l=""])::before{content:attr(data-l);display:block;font-size:.75rem;color:var(--muted)}}
.pintas{display:flex;flex-wrap:wrap;gap:8px;margin:18px 0 0}.pintas a{padding:8px 16px;border:1px solid var(--line);border-radius:99px;background:var(--card);text-decoration:none;font-weight:600}.pintas a:hover{background:var(--tint)}.versi{display:block;margin:16px 14px}@media(max-width:760px){.versi{display:none}}
/* Polesan visual: identitas kampus, kontras, ritme, dan responsivitas. */
:root{--blue:#0d5b87;--green:#8cc63e;--line:#d9e4ec;--tint:#e9f3f8}
@media(prefers-color-scheme:dark){:root{--blue:#55b5e6;--tint:#1b3449;--line:#26394c}}
body{background-image:radial-gradient(ellipse at 85% 0%,color-mix(in srgb,var(--tint) 70%,transparent),transparent 34rem)}
aside{box-shadow:8px 0 32px #092c4410;display:flex;flex-direction:column}
aside .identitas{display:flex;align-items:center;gap:11px;padding:8px 9px 20px;margin-bottom:12px;border-bottom:1px solid var(--line);text-decoration:none;color:var(--ink)}
aside .identitas .logo-pasangan{display:flex;align-items:center;gap:5px}.identitas .logo-pasangan img{width:39px;height:39px;object-fit:contain;margin:0;background:#fff;padding:4px;border:1px solid var(--line);border-radius:12px}.identitas .logo-pasangan img+img{width:35px;height:35px}
aside .identitas strong{display:block;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;font-size:.98rem;font-weight:700;letter-spacing:-.035em;line-height:1.2}
aside .identitas small{display:block;margin-top:3px;font-size:.7rem;letter-spacing:.06em;text-transform:uppercase}
nav{gap:6px}nav a{padding:11px 13px;transition:background .18s ease,transform .18s ease}nav a:hover{transform:translateX(2px)}nav a.on{box-shadow:0 6px 16px color-mix(in srgb,var(--blue) 23%,transparent)}
main{max-width:1440px;padding-top:34px}header{align-items:center;border-bottom:1px solid var(--line);position:relative;padding-bottom:22px}header:after{content:"";position:absolute;bottom:-2px;left:0;width:76px;height:4px;background:var(--green);border-radius:5px}header>div>div{color:var(--muted);font-size:.9rem}
header>a,header form button,#tema{min-height:42px;border-radius:12px}h2{letter-spacing:-.02em;margin-top:34px}.utama{gap:18px}.utama section{position:relative;overflow:hidden;min-height:168px;background:linear-gradient(135deg,#0b4266,#126b91);box-shadow:0 12px 30px #0c42651c;border:1px solid #ffffff18;border-bottom:4px solid var(--green);transition:transform .2s ease,box-shadow .2s ease}.utama section:hover{transform:translateY(-2px);box-shadow:0 17px 36px #0c426526}.utama section:after{content:"";position:absolute;width:150px;height:150px;right:-52px;top:-68px;border:1px solid #ffffff25;border-radius:50%;box-shadow:0 0 0 18px #ffffff0b,0 0 0 38px #ffffff08}.utama section>*{position:relative;z-index:1}.utama h2{margin:10px 0 5px}.kartu>*{box-shadow:0 5px 18px #102e4008;transition:transform .18s ease,box-shadow .18s ease}.kartu>*:hover{transform:translateY(-2px);box-shadow:0 10px 24px #102e4012}
.gulir{box-shadow:0 5px 20px #102e4008}th{background:var(--tint);font-weight:700;white-space:nowrap}tr:hover td{transition:background .15s ease}.pintas a{transition:transform .18s ease,background .18s ease}.pintas a:hover{transform:translateY(-1px)}:focus-visible{outline-offset:3px}
@media(max-width:760px){aside .identitas{display:none}aside{backdrop-filter:blur(14px);background:color-mix(in srgb,var(--card) 92%,transparent);box-shadow:0 -8px 28px #092c4414}nav a.on{box-shadow:none}main{padding-top:22px}header{align-items:center}header>div{flex-basis:100%}.utama section{min-height:145px}}
@media(prefers-reduced-motion:reduce){*,*:before,*:after{scroll-behavior:auto!important;transition:none!important}}
.hitung{font-variant-numeric:tabular-nums;white-space:nowrap}
.pr{display:inline-block;padding:2px 10px;border-radius:99px;font-size:.8rem;font-weight:700;border:1px solid currentColor}.pr3{color:var(--red)}.pr2{background:var(--gold);color:var(--ink)}.pr1{color:var(--muted)}
/* Nuansa lanskap: panel kaca gelap, hijau mint, dan cahaya keemasan. */
:root{--bg:#08110f;--card:#0b17159c;--ink:#f3f5ef;--muted:#c0cbc4;--blue:#a4e1b4;--tint:#ffffff16;--green:#e8c879;--gold:#e8c87924;--red:#ff9b90;--line:#ffffff2b;--on:#07120f;color-scheme:dark}
:root[data-theme=light]{--bg:#f3f4ec;--card:#fffefaad;--ink:#1d3028;--muted:#58695f;--blue:#28794e;--tint:#ffffff99;--green:#d7aa4d;--gold:#fbf0d7;--red:#a9443b;--line:#4c645354;--on:#fff;color-scheme:light}
:root[data-theme=dark]{--bg:#08110f;--card:#0b17159c;--ink:#f3f5ef;--muted:#c0cbc4;--blue:#a4e1b4;--tint:#ffffff16;--green:#e8c879;--gold:#e8c87924;--red:#ff9b90;--line:#ffffff2b;--on:#07120f;color-scheme:dark}
body{background-color:var(--bg);background-image:linear-gradient(115deg,#06100d99,#08121ab0 54%,#07110f91),url("pengingat-background.jpeg");background-position:center,center 52%;background-size:cover;background-attachment:fixed;background-repeat:no-repeat;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
:root[data-theme=light] body{background-image:linear-gradient(115deg,#f3f4ecad,#f3f4ecb8 54%,#f3f4ec99),url("pengingat-background.jpeg")}
aside{width:248px;padding:22px 15px;background:linear-gradient(165deg,#0b1917bf,#0a1515c9 64%,#081211c7);border:0;border-right:1px solid #ffffff25;box-shadow:8px 0 28px #0003;backdrop-filter:blur(18px) saturate(115%)}
aside .identitas{color:#f4f6ed;border-color:#ffffff20}
aside .identitas small{color:#b7d0bd}
aside .identitas .logo-pasangan{width:72px;height:44px;display:flex;align-items:center;justify-content:center;gap:4px;flex:none;padding:4px;border:1px solid #ffffff24;border-radius:14px;background:#ffffff0b}
aside .identitas .logo-pasangan img{width:36px;height:36px;object-fit:contain;margin:0;padding:0;border:0;border-radius:9px;background:transparent}
aside .identitas .logo-pasangan img{display:none}
aside .identitas .logo-pasangan:before{display:block;width:30px;height:30px;flex:none;border-radius:9px;background:url("taskora-mark.png") center/contain no-repeat;content:""}
aside .identitas .logo-pasangan:after{display:block;width:24px;height:24px;flex:none;border:1px solid #ffffff45;border-radius:8px;background:#f8fbf2 url("uin-mark.png") center/contain no-repeat;box-shadow:0 3px 10px #0003;content:"";animation:uin-emblem-drift 4.8s ease-in-out infinite}
@keyframes uin-emblem-drift{0%,100%{transform:translateY(0) rotate(0)}50%{transform:translateY(-3px) rotate(4deg)}}
nav{display:grid;gap:5px}
nav a{padding:11px 13px;color:#d4e4d7;border-radius:11px;font-size:.9rem;font-weight:600;transition:background .16s,color .16s,transform .16s}
nav a:hover{transform:translateX(2px);background:#ffffff10;color:#fff}
nav a.on{background:#a4e1b4;color:#092317;box-shadow:none}
nav svg{width:18px;height:18px;margin-right:9px;vertical-align:-4px}
aside .versi{margin:auto 10px 0;padding-top:22px;color:#9eb9a5;font-size:.73rem;letter-spacing:.08em;text-transform:uppercase}
main{max-width:1540px;margin-left:248px;padding:38px clamp(22px,4vw,60px) 68px}
header{align-items:center;padding-bottom:22px;border-bottom:1px solid var(--line)}
header:after{width:52px;height:3px;background:var(--blue)}
header>div>div{color:var(--muted);font-size:.87rem}
header>a,header form button,#tema{min-height:42px;padding:9px 14px;border:1px solid var(--line);border-radius:11px;background:var(--card);color:var(--ink);font-weight:650;text-decoration:none}
header>a:hover,#tema:hover{background:var(--tint)}
h1{letter-spacing:-.045em}h2{margin-top:32px;letter-spacing:-.035em}
.utama{gap:16px}
.utama section{min-height:160px;padding:21px 23px;border:1px solid #ffffff35;border-bottom:2px solid #e8c879;border-radius:14px;background:linear-gradient(135deg,#102b23c9,#0d241fb5);box-shadow:0 8px 24px #0003;backdrop-filter:blur(14px) saturate(115%)}
.utama section:hover{box-shadow:0 10px 26px #0004}
.utama section:after{display:none}
.kartu>*{border-radius:13px;box-shadow:0 5px 18px #0002;backdrop-filter:blur(14px) saturate(115%);transition:border-color .16s,background .16s}
.kartu>*:hover{transform:none;border-color:#ffffff48;box-shadow:0 6px 20px #0003}
.gulir{border-radius:13px;box-shadow:0 6px 20px #0003;backdrop-filter:blur(14px) saturate(115%)}
th{background:var(--tint);color:var(--ink);font-weight:700;white-space:nowrap}
tr:hover td{transition:background .14s}
.baris{border-radius:13px;box-shadow:0 5px 18px #0002;backdrop-filter:blur(14px) saturate(115%)}
input,select,button{border-radius:10px}
button{background:var(--blue);border-color:var(--blue)}
button:hover{filter:brightness(1.06);transform:translateY(-1px)}
:focus-visible{outline:3px solid #d5ab4f;outline-offset:3px}
.pintas a{transition:transform .16s,background .16s}
.pintas a:hover{transform:translateY(-1px)}
.pesan{border:1px solid var(--line);border-left:3px solid var(--blue);border-radius:12px;background:var(--card);box-shadow:0 8px 24px #0003;backdrop-filter:blur(16px)}
.kosong{background:var(--card);backdrop-filter:blur(14px)}
table details.admin-action{min-width:185px}
table details.admin-action summary{padding:7px 10px;border:1px solid var(--line);border-radius:9px;background:var(--card);font-size:.82rem}
table details.admin-action form{display:grid;gap:8px;margin-top:8px}
table details.admin-action label{font-size:.76rem}
table details.admin-action input{width:100%;max-width:220px}
form.aksi.hapus button{border:1px solid color-mix(in srgb,var(--red) 24%,var(--line));border-radius:9px;color:var(--red)}
@media(max-width:900px){aside{gap:12px;flex-wrap:wrap;padding:12px 15px}.identitas{flex:1 0 auto!important}nav{order:3;flex:1 0 100%;padding-bottom:2px}.versi{display:none!important}main{padding-top:25px}}
:root[data-theme=light] aside{background:linear-gradient(165deg,#194a39b8,#12372eb8 64%,#102d26b8)}
@media(max-width:760px){body{background-attachment:scroll}aside{position:fixed;inset:auto 10px 10px;z-index:8;display:block;width:auto;padding:7px;border:1px solid #ffffff24;border-radius:14px;background:#0a1715c9;box-shadow:0 10px 28px #0005;backdrop-filter:blur(18px) saturate(115%)}aside .identitas{display:none!important}nav{display:flex;order:initial;overflow-x:auto;gap:4px;padding:0;scrollbar-width:none}nav::-webkit-scrollbar{display:none}nav a{flex:0 0 auto;padding:9px 11px;color:#e3efe4;font-size:.76rem}nav a.on{background:#a4e1b4;color:#092317}nav svg{display:inline-block;margin:0 5px 0 0;vertical-align:-4px}main{margin:0;padding:22px 15px 100px}header{gap:8px;padding-bottom:17px}header>div{flex-basis:100%}header>a,header form button,#tema{min-height:38px;padding:7px 10px}.utama{grid-template-columns:1fr}.utama section{min-height:140px;padding:18px}.pesan{right:12px;bottom:78px;left:12px}table,tbody,tr,td{display:block}tr:first-child{display:none}tr{padding:6px 0;border-bottom:6px solid var(--bg)}td{padding:6px 13px;border:0}td[data-l]:not([data-l=""])::before{display:block;color:var(--muted);font-size:.73rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;content:attr(data-l)}}
@media(prefers-reduced-motion:reduce){*,*:before,*:after{scroll-behavior:auto!important;transition:none!important}}
/* Refine contrast, hierarchy, and table behavior across screen sizes. */
body{background-image:linear-gradient(115deg,#06100d66,#08121a80 54%,#07110f66),url("pengingat-background.jpeg")}
.avatar{display:inline-block;flex:none;width:46px;height:46px;border:1px solid var(--line);border-radius:50%;object-fit:cover;background:#d9e8d9;overflow:hidden}
.avatar-default{display:inline-grid;place-items:center}
.avatar-default svg{display:block;width:100%;height:100%}
.header-avatar{width:54px;height:54px}
.profile-summary{display:flex;align-items:center;gap:14px;width:max-content;max-width:100%;padding:14px 18px;border:1px solid var(--line);border-radius:14px;background:var(--card);backdrop-filter:blur(14px)}
.profile-avatar{width:72px;height:72px}
.profile-summary strong,.profile-summary small{display:block}
.profile-summary small{margin-top:4px}
.profile-form input[type=file]{padding:7px;font-size:.82rem}
.profile-form .hapus-foto{display:flex;flex:1 1 240px;align-items:center;gap:8px}
.profile-form .hapus-foto input{width:18px;height:18px}
.crop-tool{display:grid;grid-template-columns:minmax(210px,256px) minmax(220px,1fr);align-items:center;gap:18px;flex:1 1 100%;padding:16px;border:1px solid var(--line);border-radius:14px;background:var(--tint)}
.crop-circle{width:min(256px,100%);aspect-ratio:1;border:2px solid var(--blue);border-radius:50%;overflow:hidden;box-shadow:0 0 0 5px #ffffff18}
#avatar-canvas{display:block;width:100%;height:100%;touch-action:none;cursor:grab}
#avatar-canvas:active{cursor:grabbing}
.crop-controls{display:grid;gap:8px}
.crop-controls label{font-weight:700;color:var(--ink)}
.crop-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:5px}
.crop-actions .secondary-button{background:transparent;color:var(--ink);border-color:var(--line)}
#avatar-crop-status{display:block;min-height:1.4em;margin-top:5px;color:var(--muted);font-size:.84rem}
@media(max-width:620px){.crop-tool{grid-template-columns:1fr;justify-items:center}.crop-controls{width:100%}}
:root[data-theme=light] body{background-image:linear-gradient(115deg,#f3f4ec99,#f3f4ecad 54%,#f3f4ec8c),url("pengingat-background.jpeg")}
aside{width:238px;background:linear-gradient(165deg,#0b1917ad,#0a1515b8 64%,#081211b3)}
main{margin-left:238px}
nav a{position:relative;display:flex;align-items:center;gap:11px;padding:10px 12px;transform:none!important}
nav a:hover{background:#ffffff14}
nav a.on{background:#a4e1b41c;color:#f0f8f1;box-shadow:inset 3px 0 var(--blue)}
nav svg{display:block;flex:0 0 18px;width:18px;height:18px;margin:0;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;vertical-align:middle}
header:after{display:none}
header h1{font-size:clamp(1.7rem,2.4vw,2.15rem);font-weight:650}
header>div>div{font-size:.84rem;text-shadow:0 1px 5px #0005}
:root:not([data-theme=light]) header h1,:root:not([data-theme=light]) main>h2{text-shadow:0 1px 7px #0007}
main>h2{margin:28px 0 10px;font-size:1.18rem;font-weight:650}
.utama{gap:14px}
.utama section{min-height:152px}
.utama section>span{display:block;margin-bottom:10px;color:#d4e4d7;font-size:.78rem;font-weight:650;letter-spacing:.04em}
.utama section h2{font-size:1.35rem;line-height:1.25}
.utama section b{font-size:1.12rem}
.kartu>*{min-width:0}
.kartu>div{min-height:126px;display:flex;flex-direction:column;justify-content:space-between;color:var(--muted);font-size:.86rem}
.kartu>div strong{font-size:2rem;font-weight:650;line-height:1.1;font-variant-numeric:tabular-nums}
.kartu>div:nth-child(2) strong{color:var(--green)}
.kartu>div:nth-child(3) strong{color:var(--red)}
.kartu>article{display:flex;flex-direction:column}
.kartu>article h3{line-height:1.35}
.kartu>article .bar{margin:12px 0}
.gulir{width:100%;-webkit-overflow-scrolling:touch}
.minggu{scrollbar-width:thin;-webkit-overflow-scrolling:touch}
@media(min-width:761px) and (max-width:980px){
  aside{position:sticky;inset:auto;z-index:8;width:100%;height:auto;display:flex;align-items:center;flex-wrap:nowrap;gap:14px;padding:10px 18px;border:0;border-bottom:1px solid var(--line)}
  aside .identitas{flex:0 0 auto!important;margin:0;padding:0 14px 0 0;border:0;border-right:1px solid #ffffff2b}
  nav{order:initial;flex:1 1 auto;min-width:0;display:flex;overflow-x:auto;gap:4px;scrollbar-width:thin}
  nav a{flex:0 0 auto;white-space:nowrap;padding:9px 10px}
  nav svg{margin:0}
  table{min-width:680px}
  aside .versi{display:none}
  main{max-width:none;margin:0;padding:26px clamp(20px,4vw,42px) 60px}
}
@media(max-width:760px){
  aside{background:#0a1715b8}
  nav{gap:2px}
  nav a{gap:6px;padding:9px 10px;transform:none!important}
  nav a.on{background:#a4e1b4;color:#092317;box-shadow:none}
  nav svg{flex:0 0 17px;width:17px;height:17px}
  main{padding:20px 14px 100px}
  .utama{gap:10px}
  .utama section{min-height:136px;padding:17px}
  .kartu{grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px}
  .kartu>div{min-height:108px;padding:14px}
  .gulir{overflow:visible;border:0;background:transparent;box-shadow:none;backdrop-filter:none}
  table,tbody{display:block;width:100%}
  table{min-width:0}
  tr:first-child{display:none}
  tr:not(:first-child){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0;margin:0 0 10px;padding:8px;border:1px solid var(--line);border-radius:12px;background:var(--card);backdrop-filter:blur(14px) saturate(115%)}
  td{display:block;min-width:0;padding:8px 6px;border:0;overflow-wrap:anywhere}
  td[data-l]:not([data-l=""])::before{display:block;margin-bottom:3px;color:var(--muted);font-size:.68rem;font-weight:650;letter-spacing:.035em;text-transform:uppercase}
  td .aksi{display:flex;max-width:100%;flex-wrap:wrap;margin:2px 0;gap:4px}
  td .aksi button{padding:7px 8px;font-size:.78rem}
  table details.admin-action{min-width:0}
}
/* Lightweight ambient lighting and data panels. */
body::before,body::after{content:"";position:fixed;inset:0;pointer-events:none;z-index:0}
body::before{background:radial-gradient(ellipse at 18% 16%,#53a97120,transparent 35%),radial-gradient(ellipse at 82% 68%,#86c99616,transparent 38%),radial-gradient(ellipse at 48% 100%,#e8c8790c,transparent 40%);animation:ambient-light 34s ease-in-out infinite alternate}
body::after{background:radial-gradient(circle at 13% 27%,#e4f2e51a 0 1px,transparent 2px),radial-gradient(circle at 72% 18%,#e4f2e514 0 1px,transparent 2px),radial-gradient(circle at 84% 73%,#e4f2e516 0 1px,transparent 2px),radial-gradient(circle at 37% 82%,#e4f2e512 0 1px,transparent 2px);animation:ambient-particles 42s ease-in-out infinite alternate}
:root[data-theme=light] body::before{opacity:.45}
:root[data-theme=light] body::after{opacity:.35}
main{position:relative;z-index:1;animation:page-enter .2s ease-out both}
main::before{position:fixed;top:52%;left:58%;z-index:-1;width:min(48vw,420px);height:min(48vw,420px);background:url("uin-mark.png") center/contain no-repeat;content:"";filter:brightness(0) invert(1);opacity:.075;pointer-events:none;animation:uin-watermark-rotate 44s linear infinite}
aside{z-index:10}
@keyframes ambient-light{from{transform:translate3d(-1%,0,0)}to{transform:translate3d(1%,1%,0)}}
@keyframes ambient-particles{from{transform:translate3d(0,0,0)}to{transform:translate3d(0,-7px,0)}}
@keyframes page-enter{from{opacity:0}to{opacity:1}}
@keyframes toast-enter{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
.dashboard-visuals{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin:6px 0 18px}
.visual-card{min-width:0;padding:18px;border:1px solid var(--line);border-radius:14px;background:var(--card);box-shadow:0 8px 24px #0002;backdrop-filter:blur(14px) saturate(115%)}
.visual-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:16px}
.visual-heading h2{margin:0;font-size:1.04rem;line-height:1.35}
.visual-heading p{margin:5px 0 0;color:var(--muted);font-size:.8rem}
.visual-heading>a{flex:none;padding:5px 8px;border:1px solid var(--line);border-radius:8px;font-size:.78rem;text-decoration:none}
.progress-list,.workload-list{display:grid;gap:14px}
.progress-item,.workload-item{min-width:0}
.progress-meta,.workload-meta{display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin-bottom:6px}
.progress-meta strong,.workload-meta strong{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.83rem;font-weight:600}
.progress-meta span,.workload-meta span{flex:none;color:var(--muted);font-size:.76rem;font-variant-numeric:tabular-nums}
.progress-track,.workload-track{height:8px;overflow:hidden;border-radius:99px;background:var(--tint)}
.progress-track span{display:block;height:100%;border-radius:inherit;background:var(--blue);transition:width .35s ease}
.workload-total{display:flex;height:100%;overflow:hidden;border-radius:inherit;transition:width .35s ease}
.workload-total i{display:block;height:100%}
.workload-total i:first-child{background:var(--blue)}
.workload-total i:last-child{background:var(--red)}
.chart-legend{display:flex;gap:14px;margin-top:14px;color:var(--muted);font-size:.74rem}
.chart-legend span{display:flex;align-items:center;gap:6px}
.chart-legend i{width:8px;height:8px;border-radius:50%}
.legend-active{background:var(--blue)}
.legend-overdue{background:var(--red)}
.stat-card .stat-label{font-size:.8rem;font-weight:600}
.stat-card strong{font-variant-numeric:tabular-nums}
.stat-card small{font-size:.74rem}
.notifikasi-row{display:flex;align-items:center;flex-wrap:wrap;gap:10px}
.notifikasi-row #ket{min-height:1em}
.task-alarm-panel{margin:18px 0;padding:18px;border:1px solid var(--line);border-radius:14px;background:var(--card);box-shadow:0 8px 24px #0002;backdrop-filter:blur(14px) saturate(115%)}
.alarm-controls{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));align-items:end;gap:12px}
.alarm-controls label{display:grid;gap:6px;color:var(--muted);font-size:.82rem}
.alarm-controls input[type=file]{max-width:100%;font-size:.78rem}
.alarm-actions{display:flex;flex-wrap:wrap;gap:8px}
.alarm-hint,.alarm-status{grid-column:1/-1;margin:0;color:var(--muted);font-size:.78rem}
.alarm-status{min-height:1.2em;color:var(--ink)}
.deadline-meter{max-width:280px;margin-top:8px}
.deadline-track{display:block;height:8px;overflow:hidden;border-radius:99px;background:var(--tint)}
.deadline-fill{display:block;width:0;height:100%;border-radius:inherit;background:var(--blue);transition:width .45s ease,background-color .2s ease}
.deadline-meter.is-soon .deadline-fill{background:var(--green)}
.deadline-meter.is-critical .deadline-fill,.deadline-meter.is-overdue .deadline-fill{background:var(--red)}
.deadline-label{display:block;margin-top:4px;color:var(--muted);font-size:.74rem;font-variant-numeric:tabular-nums}
.deadline-meter.is-critical .deadline-label,.deadline-meter.is-overdue .deadline-label{color:var(--red);font-weight:600}
.deadline-complete{display:inline-block;margin-top:8px;color:var(--green);font-weight:600}
.visual-card .kosong{margin:0}
.reminder-simulation>label{display:grid;gap:7px;margin:12px 0;color:var(--muted);font-size:.84rem}
.wa-test-consent{display:flex!important;align-items:flex-start;gap:8px}
.wa-test-consent input{flex:none}
#reminder-channel,#reminder-message{display:block;width:100%;margin:8px 0 14px}
#reminder-message{min-height:130px;padding:12px;resize:vertical;font:inherit}
.reminder-preview{min-height:90px;margin:12px 0 0;padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--card);white-space:pre-wrap;overflow-wrap:anywhere}
.kartu>article{transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease}
.kartu>article:hover{transform:translateY(-2px);border-color:#ffffff48;box-shadow:0 9px 24px #0003}
.pesan{animation:toast-enter .2s ease-out both}
button,header>a,.pintas a{transition:transform .16s ease,background-color .16s ease,border-color .16s ease,box-shadow .16s ease}
.sidebar-toggle,.drawer-close,.mobile-menu-toggle{display:grid;place-items:center;min-width:36px;width:36px;height:36px;padding:0;border:1px solid var(--line);border-radius:9px;background:var(--card);color:var(--ink);cursor:pointer}
.sidebar-toggle{position:absolute;top:23px;right:13px;z-index:2}
.sidebar-toggle svg,.drawer-close svg,.mobile-menu-toggle svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.mobile-menu-toggle{display:none}
.drawer-close{display:none}
.drawer-scrim{display:none}
@media(min-width:981px){
  aside{transition:width .22s ease}
  main{transition:margin-left .22s ease}
  :root[data-sidebar=collapsed] aside{width:78px;padding-right:10px;padding-left:10px}
  :root[data-sidebar=collapsed] main{margin-left:78px}
  :root[data-sidebar=collapsed] aside .identitas{justify-content:center;margin-bottom:48px;padding:8px 0 16px}
  :root[data-sidebar=collapsed] aside .identitas .logo-pasangan{width:56px;gap:2px}
  :root[data-sidebar=collapsed] aside .identitas .logo-pasangan:before{width:24px;height:24px}
  :root[data-sidebar=collapsed] aside .identitas .logo-pasangan:after{width:18px;height:18px}
  :root[data-sidebar=collapsed] aside .identitas>span:last-child{display:none}
  :root[data-sidebar=collapsed] aside .sidebar-toggle{top:86px;right:22px;transform:rotate(180deg)}
  :root[data-sidebar=collapsed] aside .versi{display:none}
  :root[data-sidebar=collapsed] aside nav a{justify-content:center;gap:0;padding:11px 8px;font-size:0}
  :root[data-sidebar=collapsed] aside nav a:hover::after,:root[data-sidebar=collapsed] aside nav a:focus-visible::after{position:absolute;left:calc(100% + 10px);z-index:30;padding:7px 10px;border:1px solid var(--line);border-radius:8px;background:#0b1715ed;color:var(--ink);content:attr(data-label);font-size:.78rem;font-weight:600;white-space:nowrap;box-shadow:0 6px 18px #0004}
}
@media(min-width:761px) and (max-width:980px){.sidebar-toggle,.drawer-close,.mobile-menu-toggle{display:none}}
@media(max-width:760px){
  aside{position:fixed;inset:0 auto 0 0;z-index:21;width:min(84vw,300px);height:100vh;height:100dvh;display:flex;flex-direction:column;gap:0;padding:18px 14px;border:0;border-right:1px solid #ffffff35;border-radius:0 16px 16px 0;background:#0a1715ed;box-shadow:12px 0 36px #0005;backdrop-filter:blur(18px) saturate(115%);transform:translateX(-105%);transition:transform .22s ease}
  body.drawer-open aside{transform:translateX(0)}
  body.drawer-open{overflow:hidden}
  .drawer-scrim{position:fixed;inset:0;z-index:20;display:none;width:100%;height:100%;padding:0;border:0;border-radius:0;background:#030907a6;backdrop-filter:blur(2px)}
  .drawer-scrim:hover{transform:none;filter:none}
  body.drawer-open .drawer-scrim{display:block}
  .sidebar-toggle{display:none}
  .drawer-close{position:absolute;top:18px;right:13px;z-index:2;display:grid}
  .mobile-menu-toggle{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:auto;padding:0 11px;font-size:.84rem;font-weight:600}
  .mobile-menu-toggle svg{flex:none}
  aside .identitas{display:flex!important;flex:none;margin:0;padding:5px 42px 18px 4px}
  aside nav{display:grid;order:initial;flex:1 1 auto;overflow-y:auto;overflow-x:hidden;gap:5px;padding:16px 0}
  aside nav a{flex:none;gap:11px;padding:11px 12px;font-size:.9rem;white-space:normal}
  aside nav a.on{background:#a4e1b41c;color:#f0f8f1;box-shadow:inset 3px 0 var(--blue)}
  aside nav svg{display:block;flex:0 0 18px;width:18px;height:18px;margin:0}
  aside .versi{display:block!important;margin:auto 10px 0}
  main{padding-bottom:48px}
  .dashboard-visuals{grid-template-columns:1fr;gap:10px}
  .visual-card{padding:15px}
}
:root{--color-void-canvas:#08110f;--color-graphite:#10221b;--color-frosted-glass:#d4d4d4;--color-snow-white:#fff;--color-bone:#f3f5ef;--color-ash:#c0cbc4;--color-slate:#99aaa0;--color-smoke:#b4c3b9;--color-hairline:#ffffff24;--color-gold:#e8c879;--gradient-forest-gold:linear-gradient(90deg,transparent 0%,transparent 38%,rgba(232,200,121,.7) 50%,transparent 62%,transparent 100%);--font-dm-sans:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;--font-geist:Inter,ui-sans-serif,system-ui,sans-serif;--bg:#08110f;--card:#0b1715d9;--ink:#f3f5ef;--muted:#c0cbc4;--blue:#a4e1b4;--tint:#ffffff16;--green:#a4e1b4;--gold:#e8c87924;--red:#ff9b90;--line:#ffffff2b;--on:#07120f;--radius-ui:10px;--radius-panels:24px;--radius-buttons:9999px;--shadow-subtle:inset 0 0 0 1px #ffffff1a;color-scheme:dark}
:root[data-theme=light]{--bg:#f3f4ec;--card:#fffefaed;--ink:#1d3028;--muted:#58695f;--blue:#28794e;--tint:#e7f0e8;--green:#28794e;--gold:#fbf0d7;--red:#a9443b;--line:#4c645354;--on:#fff;color-scheme:light}
body{font-family:var(--font-dm-sans);line-height:1.5;background-color:var(--bg);background-image:linear-gradient(115deg,#06100fe8,#10231bd9 54%,#07110fe8),url("pengingat-background.jpeg");background-position:center,center 52%;background-size:cover;background-attachment:fixed;background-repeat:no-repeat}
:root[data-theme=light] body{background-image:linear-gradient(115deg,#f3f4ece8,#f3f4ece0 54%,#f3f4ece8),url("pengingat-background.jpeg")}
body::before{background:radial-gradient(ellipse at 82% 6%,#e8c8791c,transparent 36rem);animation:ambient-light 34s ease-in-out infinite alternate}
body::after{background:radial-gradient(circle at 13% 27%,#ffffff1a 0 1px,transparent 2px),radial-gradient(circle at 72% 18%,#ffffff14 0 1px,transparent 2px),radial-gradient(circle at 84% 73%,#ffffff16 0 1px,transparent 2px),radial-gradient(circle at 37% 82%,#ffffff12 0 1px,transparent 2px),radial-gradient(circle at 62% 44%,#a4e1b41c 0 1px,transparent 2px)}
:root[data-theme=light] body::before,:root[data-theme=light] body::after{opacity:.3}
aside{background:linear-gradient(165deg,#0b1917e8,#0a1515e8 64%,#081211e8);border-right:1px solid #ffffff24;box-shadow:8px 0 28px #0003;backdrop-filter:blur(16px) saturate(115%)}
:root[data-theme=light] aside{background:linear-gradient(165deg,#194a39e8,#12372ee8 64%,#102d26e8);border-right-color:#ffffff24}
aside .identitas .logo-pasangan{border-color:#ffffff24;background:#10221b}
nav a{border-radius:12px;color:#d4e4d7}
nav a:hover:not(.on){background:#ffffff12;color:#fff}
nav a.on,aside nav a.on{border-radius:12px;background:#e8c879;color:#14251c;box-shadow:0 6px 18px #e8c87926}
:root[data-theme=light] nav a{color:#425d4e}
:root[data-theme=light] nav a:hover:not(.on){background:#28794e12;color:#17452d}
:root[data-theme=light] nav a.on,:root[data-theme=light] aside nav a.on{background:#d7aa4d;color:#1d3028}
main{font-family:var(--font-dm-sans);color:var(--ink)}
h1,h2{font-family:var(--font-dm-sans);font-weight:700;letter-spacing:-.035em}
.visual-heading h2{font-family:var(--font-geist);font-weight:600}
header{border-bottom-color:#ffffff24}
:root[data-theme=light] header{border-bottom-color:#4c645354}
header:after{left:0;width:100%;height:1px;background:var(--gradient-forest-gold)}
header>a{border-color:transparent;border-radius:9999px;background:transparent;color:var(--ink)}
header>a:hover{background:#ffffff12}
header form button,#tema,.mobile-menu-toggle{border:1px solid #ffffff24;border-radius:9999px;background:#10221b;color:#f3f5ef}
header form button:hover,#tema:hover,.mobile-menu-toggle:hover{background:#18352a}
:root[data-theme=light] header form button,:root[data-theme=light] #tema,:root[data-theme=light] .mobile-menu-toggle{border-color:#4c645354;background:#fff;color:#1d3028}
button{border-color:#f0d591;border-radius:9999px;background:#e8c879;color:#14251c;font-family:var(--font-dm-sans);font-weight:650;letter-spacing:0;box-shadow:0 5px 16px #e8c87924}
button:hover{border-color:#f4dfaa;background:#f0d591;filter:none;box-shadow:0 7px 20px #e8c87936}
:root[data-theme=light] button{border-color:#28794e;background:#28794e;color:#fff;box-shadow:none}
:root[data-theme=light] button:hover{border-color:#1d6840;background:#1d6840}
button:disabled{border-color:#64766b;background:#64766b;color:#d0d9d2;box-shadow:none}
.saring button,.pilih button{border:1px solid #ffffff24;border-radius:9999px;background:transparent;color:#c0cbc4}
.saring button.on,.pilih button.on{background:#e8c879;color:#14251c}
:root[data-theme=light] .saring button,:root[data-theme=light] .pilih button{border-color:#4c645354;background:transparent;color:#58695f}
:root[data-theme=light] .saring button.on,:root[data-theme=light] .pilih button.on{background:#28794e;color:#fff}
.hapus button,form.aksi.hapus button{border-color:#ff9b9040;background:transparent;color:#ff9b90;box-shadow:none}
input:not([type=checkbox]):not([type=radio]),select,textarea{border:1px solid #ffffff24;border-radius:10px;background:#10221bd9;color:#f3f5ef}
input::placeholder,textarea::placeholder{color:#99aaa0}
select{background-color:#10221b;color:#f3f5ef}
input:focus,select:focus,textarea:focus{border-color:#a4e1b4;outline:0;box-shadow:0 0 0 3px #a4e1b426}
:root[data-theme=light] input:not([type=checkbox]):not([type=radio]),:root[data-theme=light] select,:root[data-theme=light] textarea{border-color:#4c645354;background:#fff;color:#1d3028}
:root[data-theme=light] input::placeholder,:root[data-theme=light] textarea::placeholder{color:#687c70}
:focus-visible{outline:2px solid #e8c879;outline-offset:3px}
.utama section{border:1px solid #ffffff2b;border-radius:24px;background:linear-gradient(135deg,#102b23d9,#0d241fce);box-shadow:0 8px 24px #0003;backdrop-filter:blur(14px) saturate(115%)}
.utama section:hover{box-shadow:var(--shadow-subtle)}
:root[data-theme=light] .utama section{border-color:#4c645354;background:#fffefaed;color:#1d3028}
.kartu>*,.visual-card,.task-alarm-panel,.baris,.minggu>div,.profile-summary,.crop-tool,.gulir{border:1px solid #ffffff24;border-radius:20px;background:#0b1715b8;box-shadow:0 8px 24px #0002;backdrop-filter:blur(14px) saturate(115%)}
:root[data-theme=light] .kartu>*,:root[data-theme=light] .visual-card,:root[data-theme=light] .task-alarm-panel,:root[data-theme=light] .baris,:root[data-theme=light] .minggu>div,:root[data-theme=light] .profile-summary,:root[data-theme=light] .crop-tool,:root[data-theme=light] .gulir{border-color:#4c645354;background:#fffefaed}
.kartu>*:hover,.kartu>article:hover{border-color:#ffffff38;box-shadow:var(--shadow-subtle)}
:root[data-theme=light] .kartu>*:hover,:root[data-theme=light] .kartu>article:hover{border-color:#4c645380}
th,td{border-color:#ffffff18}
th{background:#10221b;color:#c0cbc4}
tr:hover td{background:#ffffff0d}
:root[data-theme=light] th,:root[data-theme=light] td{border-color:#4c645324}
:root[data-theme=light] th{background:#e9eee5;color:#58695f}
:root[data-theme=light] tr:hover td{background:#28794e0b}
.bar,.progress-track,.workload-track,.deadline-track{background:#ffffff1a}
:root[data-theme=light] .bar,:root[data-theme=light] .progress-track,:root[data-theme=light] .workload-track,:root[data-theme=light] .deadline-track{background:#4c645324}
.bar i,.progress-track span,.workload-total i:first-child,.deadline-fill{background:linear-gradient(90deg,#a4e1b4,#e8c879)}
:root[data-theme=light] .bar i,:root[data-theme=light] .progress-track span,:root[data-theme=light] .workload-total i:first-child{background:linear-gradient(90deg,#28794e,#d7aa4d)}
.workload-total i:last-child,.deadline-meter.is-critical .deadline-fill,.deadline-meter.is-overdue .deadline-fill{background:#ff9b90}
.deadline-meter.is-soon .deadline-fill{background:#e8c879}
.deadline-complete{color:var(--muted)}
.deadline-meter.is-critical .deadline-label,.deadline-meter.is-overdue .deadline-label{color:#ff9b90}
.pesan{border:1px solid #ffffff24;border-left:3px solid #e8c879;border-radius:19px;background:#0b1715e8;box-shadow:0 8px 24px #0003;backdrop-filter:blur(14px)}
:root[data-theme=light] .pesan{border-color:#4c645354;background:#fffefaed}
.kosong{border-color:#ffffff35;background:#0b171580}
:root[data-theme=light] .kosong{border-color:#4c645354;background:#fffefaed}
details.tambah summary,summary,a{color:inherit}
a{text-underline-offset:3px}
a:hover{color:#a4e1b4}
:root[data-theme=light] a:hover{color:#17452d}
.sidebar-toggle,.drawer-close,.mobile-menu-toggle{border-color:#ffffff24;border-radius:9999px;background:#10221b;color:#f3f5ef}
:root[data-theme=light] .sidebar-toggle,:root[data-theme=light] .drawer-close,:root[data-theme=light] .mobile-menu-toggle{border-color:#4c645354;background:#fff;color:#1d3028}
@media(max-width:760px){body{background-attachment:scroll}aside{background:#0a1715ed;border-color:#ffffff24;box-shadow:0 -8px 28px #0004}.utama section{border-radius:19px}}
.notif-badge{display:inline-flex;min-width:19px;height:19px;align-items:center;justify-content:center;margin-left:8px;padding:0 5px;border-radius:999px;background:#e8c879;color:#14251c;font-size:.68rem;font-weight:700;line-height:1}
.group-panel{margin:18px 0;padding:18px;border:1px solid var(--line);border-radius:24px;background:var(--card);box-shadow:var(--shadow-subtle)}
.group-panel .visual-heading{display:flex;align-items:center;justify-content:space-between;gap:12px}
.group-panel .visual-heading h2{margin:0}
.group-panel .visual-heading p{margin:5px 0 0;color:var(--muted)}
.group-panel .visual-heading form{margin:0}
.group-panel h3{margin:20px 0 8px;font-size:1rem}
.group-panel .baris{margin:12px 0}
.group-panel .gulir{margin:8px 0 16px}
.focus-shield #mainMenu,.focus-shield #drawerScrim,.focus-shield .pintas,.focus-shield main>header>a,.focus-shield #tema{display:none!important}
.focus-shield main{margin:0 auto;max-width:1050px}
.focus-shield main>header{position:sticky;top:0;z-index:4;padding:8px 0;background:var(--bg)}
.focus-shield main>header:after{display:none}
.campus-quick-view{border-left:4px solid var(--green)}
@media(max-width:760px){.group-panel{padding:14px;border-radius:19px}.group-panel .visual-heading{align-items:flex-start}}
.trend-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:14px;margin:14px 0 24px}
.trend-card{min-width:0;padding:16px;border:1px solid var(--line);border-radius:24px;background:var(--card);box-shadow:var(--shadow-subtle)}
.trend-card h3{margin:0 0 8px;font-size:.98rem;font-weight:600;letter-spacing:-.015em}
.trend-svg{display:block;width:100%;height:auto;overflow:visible;color:var(--muted)}
.trend-svg text{fill:currentColor;font:11px Inter,ui-sans-serif,system-ui,sans-serif}
.trend-gridline{stroke:currentColor;stroke-width:1;opacity:.16}
.trend-line{fill:none;stroke:#e8c879;stroke-width:2.5;stroke-linecap:round;stroke-linejoin:round}
.trend-svg circle{fill:#e8c879;stroke:var(--card);stroke-width:2}
@media(max-width:760px){.trend-card{padding:12px;border-radius:19px}}
@media(prefers-reduced-motion:reduce){body::before,body::after,main,main::before,.pesan,.logo-pasangan:after{animation:none!important}.progress-track span,.workload-total,.sidebar-toggle,.mobile-menu-toggle{transition:none!important}}
/* ===== Polesan UI/UX ===== */
html{scroll-behavior:smooth;scroll-padding-top:16px}
.skip-link{position:fixed;left:14px;top:-64px;z-index:100;padding:10px 18px;border-radius:9999px;background:#e8c879;color:#14251c;font-weight:700;text-decoration:none;transition:top .15s}
.skip-link:focus{top:14px}
main:focus{outline:0}
table td,table th,.stat-card strong,.kartu strong{font-variant-numeric:tabular-nums}
button,header>a,.pintas a{min-height:42px}
button:active:not(:disabled){transform:scale(.98)}
button:disabled,button[aria-busy=true]{opacity:.65;cursor:progress;transform:none}
details.tambah>summary{display:inline-flex;align-items:center;gap:8px;min-height:42px;padding:9px 18px;border:1px dashed var(--line);border-radius:9999px;background:var(--card);color:var(--ink);list-style:none;transition:border-color .16s,background .16s}
details.tambah>summary::-webkit-details-marker{display:none}
details.tambah>summary:hover{border-color:var(--blue);background:var(--tint)}
details.tambah[open]>summary{border-style:solid;border-color:var(--blue);color:var(--blue)}
details.tambah[open]>form{animation:page-enter .2s ease-out both}
input:user-invalid,select:user-invalid,textarea:user-invalid{border-color:var(--red)!important;box-shadow:0 0 0 3px color-mix(in srgb,var(--red) 22%,transparent)}
.pilih button{min-height:38px;padding:7px 14px}
.pesan{display:flex;align-items:flex-start;gap:12px;max-width:min(440px,calc(100vw - 32px));transition:opacity .25s,transform .25s}
.pesan.keluar{opacity:0;transform:translateY(8px)}
.pesan.salah{border-left-color:var(--red)}
.pesan-tutup{flex:none;min-height:0;width:26px;height:26px;padding:0;border:0;border-radius:50%;background:transparent;color:var(--muted);font-size:1.2rem;line-height:1;box-shadow:none}
.pesan-tutup:hover{background:var(--tint);color:var(--ink);box-shadow:none}
.kosong{padding:32px 24px}
@media(max-width:760px){input,select,textarea{font-size:16px}input:not([type=checkbox]):not([type=radio]),select,button{min-height:44px}.pesan{bottom:14px}}
/* ===== Tema putih ===== */
:root[data-theme=light]{--bg:#f4f6f0;--card:#ffffffeb;--ink:#1b2d25;--muted:#55675d;--blue:#1f6f45;--green:#1f6f45;--tint:#e8f1e9;--line:#c9d6cc;--red:#b3392f}
:root[data-theme=light] body{background-image:linear-gradient(115deg,#f7f8f2f2,#eef3ebe8 54%,#f7f8f2f2),url("pengingat-background.jpeg")}
:root[data-theme=light] aside{background:#fffffff0;border-right:1px solid var(--line);box-shadow:6px 0 24px #1b2d2512}
:root[data-theme=light] aside .identitas{color:var(--ink);border-color:var(--line)}
:root[data-theme=light] aside .identitas small,:root[data-theme=light] aside .versi{color:var(--muted)}
:root[data-theme=light] aside .identitas .logo-pasangan{background:#f1f5ee;border-color:var(--line)}
:root[data-theme=light] nav a{color:#34493d}
:root[data-theme=light] nav a:hover:not(.on){background:#1f6f4512;color:#14301f}
:root[data-theme=light] aside nav a.on,:root[data-theme=light] nav a.on{background:#1f6f45;color:#fff;box-shadow:0 6px 16px #1f6f4538}
:root[data-theme=light][data-sidebar=collapsed] aside nav a:hover::after,:root[data-theme=light][data-sidebar=collapsed] aside nav a:focus-visible::after{background:#fff;color:var(--ink)}
:root[data-theme=light] header>a:hover{background:var(--tint)}
:root[data-theme=light] header>div>div{text-shadow:none}
:root[data-theme=light] .utama section{background:linear-gradient(135deg,#fff,#eef5ea);color:var(--ink);border-color:var(--line);border-bottom:3px solid #d7aa4d;box-shadow:0 8px 22px #1b2d2512}
:root[data-theme=light] .utama section>span{color:var(--muted)}
:root[data-theme=light] .utama a{color:var(--blue)}
:root[data-theme=light] .utama b,:root[data-theme=light] .utama h2{color:var(--ink)}
:root[data-theme=light] main::before{filter:brightness(0);opacity:.05}
:root[data-theme=light] .hapus button,:root[data-theme=light] form.aksi.hapus button{border-color:#b3392f55;color:var(--red)}
:root[data-theme=light] .hapus button:hover,:root[data-theme=light] form.aksi.hapus button:hover{background:#b3392f12}
:root[data-theme=light] .pesan-tutup{background:transparent;border:0;color:var(--muted);box-shadow:none}
:root[data-theme=light] .pesan-tutup:hover{background:var(--tint);color:var(--ink)}
:root[data-theme=light] :focus-visible{outline-color:#1f6f45}
:root[data-theme=light] .trend-line{stroke:#b8892f}
:root[data-theme=light] .trend-svg circle{fill:#b8892f}
:root[data-theme=light] .notif-badge{background:#d7aa4d;color:#1b2d25}
:root[data-theme=light] .skip-link{background:#1f6f45;color:#fff}
:root[data-theme=light] .ingat{border:1px solid #d7aa4d66}
:root[data-theme=light] .gulir,:root[data-theme=light] .kartu>*,:root[data-theme=light] .visual-card,:root[data-theme=light] .baris,:root[data-theme=light] .group-panel,:root[data-theme=light] .trend-card{box-shadow:0 4px 16px #1b2d2510}
@media(max-width:760px){:root[data-theme=light] aside{background:#fffffff5;border:1px solid var(--line);box-shadow:12px 0 36px #1b2d2530}:root[data-theme=light] .drawer-scrim{background:#1b2d2570}}
</style>
<script>try{document.documentElement.dataset.theme=localStorage.getItem('tema')||'dark';if(localStorage.getItem('menu-samping')==='ringkas')document.documentElement.dataset.sidebar='collapsed'}catch(e){document.documentElement.dataset.theme='dark'}</script></head><body>
<a class=skip-link href=#isi>Lewati ke konten</a>
<?php if($me) { echo '<aside id=mainMenu><a class=identitas href="?p=hari"><span class=logo-pasangan><img src=pengingat-logo.svg alt=""></span><span><strong>Taskora</strong><small>'.($me['role']==='admin'?'Administrator':'UIN SGD Bandung').'</small></span></a><button type=button class=sidebar-toggle id=sidebarToggle aria-controls=mainNav aria-expanded=true aria-label="Ciutkan sidebar" title="Ciutkan sidebar"><svg viewBox="0 0 24 24" aria-hidden=true><path d="M15 18l-6-6 6-6"/></svg></button><button type=button class=drawer-close id=drawerClose aria-label="Tutup menu"><svg viewBox=0 0 24 24 aria-hidden=true><path d="M6 6l12 12M18 6L6 18"/></svg></button><nav id=mainNav aria-label="Menu utama">';
$menu=['hari'=>'Hari ini','mk'=>'Mata kuliah','jadwal'=>'Jadwal','tugas'=>'Tugas','kelompok'=>'Kelompok','kalender'=>'Kalender','fokus'=>'Fokus','pengingat'=>'Pengingat','notifikasi'=>'Riwayat','catatan'=>'Catatan','progres'=>'Progres','laporan'=>'Laporan','atur'=>'Pengaturan'];
$menu['inovasi']='Ruang inovasi';
if($me['role']==='admin') $menu['admin']='Akun pengguna';
foreach($menu as $k=>$v) { $label=e($v); $badge=$k==='notifikasi'&&$notifBelumDibaca?'<span class=notif-badge>'.min($notifBelumDibaca,99).'</span>':''; $ikon=$k==='admin'?'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M20 8v6M23 11h-6':($k==='inovasi'?'M12 3v18M3 12h18M5.6 5.6l12.8 12.8M18.4 5.6 5.6 18.4':IKON[$k]); echo "<a href='?p=$k'".($k==$page?" class=on aria-current=page":'')." title='$label' data-label='$label' aria-label='$label'><svg viewBox='0 0 24 24' aria-hidden=true><path d='".$ikon."'/></svg>$label$badge</a>"; }
echo '</nav><small class=versi>Versi 6</small></aside>'; } ?>
<?php if($me) echo '<button type=button class=drawer-scrim id=drawerScrim aria-label="Tutup menu"></button>'; ?>
<main id=isi tabindex=-1><header><?php if($me) echo avatarMarkup($me['avatar_gender'] ?? 'laki-laki',$me['foto_profil'] ?? '','header-avatar'); ?><div><h1><?= $me ? 'Halo, '.e($me['nama']) : 'Taskora' ?></h1><div><?= HARI[date('N')].', '.date('d-m-Y H:i') ?></div></div><?php if($me) echo '<button type=button class=mobile-menu-toggle id=mobileMenuToggle aria-controls=mainMenu aria-expanded=false aria-label="Buka menu"><svg viewBox="0 0 24 24" aria-hidden=true><path d="M4 6h16M4 12h16M4 18h16"/></svg><span>Menu</span></button>'; ?><a href="https://lms.uinsgd.ac.id/my-course" target=_blank rel=noopener>Buka eKnows</a><button type=button id=tema>Ganti tema</button><?php if($me) echo '<button type=button id=focusShield aria-pressed=false>Aktifkan Focus Shield</button>'.form('keluar','','Keluar','aksi'); ?></header>
<?php if(isset($_SESSION['msg'])) { $pesanStatus=(string)$_SESSION['msg']; $kelasStatus=preg_match('/berhasil|tersimpan|ditandai|dikeluarkan|diterapkan|diperbarui|dimuat|dihapus/i',$pesanStatus)?'':' salah'; echo '<p role=status class="pesan'.$kelasStatus.'">'.e($pesanStatus).'</p>'; unset($_SESSION['msg']); }
if($me['role']==='admin' && $page==='admin') {
  $users=all("SELECT id,nim,nama,role,avatar_gender,email,whatsapp FROM mahasiswa ORDER BY role DESC,nama");
  $rows=[];
  foreach($users as $u) {
    $accountLabel=accountIdentifierLabel($u);
    $select="<select name=role aria-label='Peran ".e($accountLabel)."'><option value=user".($u['role']==='user'?' selected':'').">User<option value=admin".($u['role']==='admin'?' selected':'').">Admin</select>";
    $reset='-'; $delete='-';
    if($u['role']==='user') {
      $id=(int)$u['id'];
      $reset="<details class=admin-action><summary>Atur password</summary>".form('admin_password',"<input type=hidden name=id value=$id><label>Password baru<input type=password name=sandi_baru minlength=8 maxlength=64 required autocomplete=new-password></label><label>Ulangi password<input type=password name=ulang_sandi minlength=8 maxlength=64 required autocomplete=new-password></label>",'Simpan','aksi')."</details>";
      $delete=str_replace('Hapus data ini beserta turunannya?','Hapus akun user dan seluruh data kuliahnya? Tidak dapat dibatalkan.',hapus('admin_delete_user',$id));
    }
    $rows[]=[e($accountLabel),e($u['nama']),e(ucfirst($u['role'])),e(ucfirst($u['avatar_gender'])),form('admin_role',"<input type=hidden name=id value=".(int)$u['id'].">$select",'Simpan','aksi'),$reset,$delete];
  }
  $buatAkun=form('admin_create_account',"<label>NIM / nama akun<input name=nim maxlength=40 required></label><label>Nama lengkap<input name=nama maxlength=150 required></label><label>Jenis akun<select name=role><option value=user>User<option value=admin>Admin</select></label><label>Avatar default<select name=avatar_gender><option value=laki-laki>Laki-laki<option value=perempuan>Perempuan</select></label><label>Password<input type=password name=sandi_baru minlength=8 maxlength=64 required autocomplete=new-password></label><label>Ulangi password<input type=password name=ulang_sandi minlength=8 maxlength=64 required autocomplete=new-password></label>",'Buat akun');
  echo '<h2>Manajemen akun</h2><p>Admin memakai semua fitur kuliah untuk data akunnya sendiri. Buat akun user/admin, ubah peran, reset password user, atau hapus akun user.</p>'.lipat('Buat akun user atau admin',$buatAkun).table(['NIM / akun','Nama','Peran','Avatar','Ubah peran','Password','Hapus user'],$rows,'Belum ada akun.');
  echo '<h2>Akun saya</h2><p>'.e(accountIdentifierLabel($me)).' · Administrator</p>';
}
elseif($page=='hari') {
  $p=$pengingatAktif; foreach($p as $x) echo '<p class=ingat>'.e($x['text']).'</p>';
  $n=all("SELECT t.judul,t.deadline_epoch d,m.nama FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.status='belum' AND t.deadline_epoch>=? ORDER BY d LIMIT 1",$uid,time())[0] ?? null;
  $k=all("SELECT m.nama,j.jam_mulai,j.ruangan FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.mahasiswa_id=? AND j.hari=? AND j.jam_selesai>=? ORDER BY j.jam_mulai LIMIT 1",$uid,date('N'),date('H:i:s'))[0] ?? null;
  echo '<p class=pintas><a href="?p=tugas#tambah">+ Tugas</a><a href="?p=kelompok">+ Kelompok</a><a href="?p=jadwal#tambah">+ Jadwal</a><a href="?p=kalender">+ Agenda</a><a href="?p=fokus">Mulai fokus</a><a href="?p=notifikasi">Riwayat notifikasi</a><a href="?p=catatan#tambah">+ Catatan</a></p>';
  echo '<div class=utama><section><span>Kuliah berikutnya</span>'.($k?'<h2>'.e($k['nama']).'</h2><p>'.substr($k['jam_mulai'],0,5).' di '.e($k['ruangan']?:'ruang belum diisi').'</p>':'<h2>Tidak ada lagi hari ini</h2><p><a href="?p=jadwal">Lihat jadwal minggu ini</a></p>').'</section>';
  echo '<section><span>Deadline terdekat</span>'.($n?'<h2>'.e($n['judul']).'</h2><p>'.e($n['nama']).'</p><b data-batas='.(int)$n['d'].'>'.date('d-m-Y H:i',$n['d']).'</b>':'<h2>Belum ada tugas</h2><p><a href="?p=tugas">Catat tugas baru</a></p>').'</section></div>';
  echo '<h2>Kalender akademik</h2>'.kartuKalender(2).'<p><a href="?p=kalender">Lihat kalender lengkap</a></p>';
  $r=rekap(); echo '<div class=kartu>';
  $stat=[
    ['Mata kuliah',count($r),'Semester ini'],
    ['Tugas aktif',(int)array_sum(array_column($r,'aktif')),'Belum selesai'],
    ['Tugas terlambat',(int)array_sum(array_column($r,'lewat')),'Perlu ditinjau']
  ];
  $nilaiDashboard=array_values(array_filter(array_map(fn($m)=>$m['nilai_terkini']===null?null:(float)$m['nilai_terkini'],$mk),fn($v)=>$v!==null));
  if($nilaiDashboard) $stat[]=['Rata-rata nilai',number_format(array_sum($nilaiDashboard)/count($nilaiDashboard),1),'Nilai input manual'];
  foreach($stat as [$label,$nilai,$keterangan]) echo '<div class=stat-card><span class=stat-label>'.e($label).'</span><strong>'.$nilai.'</strong><small>'.e($keterangan).'</small></div>';
  echo '</div><div class=dashboard-visuals>';
  echo '<section class=visual-card aria-labelledby=judul-kehadiran><div class=visual-heading><div><h2 id=judul-kehadiran>Kehadiran per mata kuliah</h2><p>Persentase hadir dari absensi tercatat.</p></div><a href="?p=laporan">Laporan</a></div>';
  if(!$r) echo '<p class=kosong>Tambahkan mata kuliah untuk melihat progres.</p>';
  else {
    echo '<div class=progress-list>';
    foreach($r as $x) {
      $hadir=(int)$x['hadir']; $total=(int)$x['total']; $persen=$total?(int)round($hadir*100/$total):0; $nama=e($x['nama']);
      echo '<div class=progress-item><div class=progress-meta><strong>'.$nama.'</strong><span>'.($total?"$hadir/$total · $persen%":'Belum ada data').'</span></div><div class=progress-track role=progressbar aria-label="Kehadiran '.$nama.'" aria-valuenow="'.$persen.'" aria-valuemin=0 aria-valuemax=100><span style="width:'.$persen.'%"></span></div></div>';
    }
    echo '</div>';
  }
  echo '</section><section class=visual-card aria-labelledby=judul-beban><div class=visual-heading><div><h2 id=judul-beban>Beban tugas</h2><p>Tugas aktif dan terlambat per mata kuliah.</p></div><a href="?p=tugas">Tugas</a></div>';
  $maxBeban=1; foreach($r as $x) $maxBeban=max($maxBeban,(int)$x['aktif']+(int)$x['lewat']);
  $adaTugas=false;
  foreach($r as $x) if((int)$x['aktif']+(int)$x['lewat']>0) $adaTugas=true;
  if(!$adaTugas) echo '<p class=kosong>Belum ada tugas aktif atau terlambat.</p>';
  else {
    echo '<div class=workload-list>';
    foreach($r as $x) {
      $aktif=(int)$x['aktif']; $lewat=(int)$x['lewat']; $jumlah=$aktif+$lewat;
      if(!$jumlah) continue;
      $lewatPct=(int)round($lewat*100/$jumlah); $aktifPct=100-$lewatPct; $lebar=(int)round($jumlah*100/$maxBeban); $nama=e($x['nama']);
      echo '<div class=workload-item><div class=workload-meta><strong>'.$nama.'</strong><span>'.$jumlah.'</span></div><div class=workload-track role=img aria-label="'.$nama.': '.$aktif.' aktif, '.$lewat.' terlambat"><span class=workload-total style="width:'.$lebar.'%"><i style="width:'.$aktifPct.'%"></i><i style="width:'.$lewatPct.'%"></i></span></div></div>';
    }
    echo '</div><div class=chart-legend><span><i class=legend-active></i>Aktif</span><span><i class=legend-overdue></i>Terlambat</span></div>';
  }
  echo '</section></div><p class=notifikasi-row><button type=button id=notif>Nyalakan notifikasi browser</button> <small id=ket></small></p>';
  echo '<script>const P='.json_encode($p,JSON_HEX_TAG|JSON_HEX_AMP).',userScope='.json_encode((string)$uid).';
  const b=document.getElementById("notif"),k=document.getElementById("ket");
  function kirim(){if(!("Notification" in window)||Notification.permission!=="granted")return;b.hidden=true;k.textContent="Notifikasi aktif selama halaman ini terbuka.";
    P.forEach(t=>{const id="n:"+userScope+":"+t.key;if(!localStorage.getItem(id)){new Notification("Taskora",{body:t.text,icon:"taskora-mark.png",tag:"reminder-"+userScope+"-"+t.key});localStorage.setItem(id,"1")}})}
  b.onclick=()=>{if(!("Notification" in window)){k.textContent="Browser ini tidak mendukung notifikasi.";return}Notification.requestPermission().then(x=>{if(x==="granted")kirim();else k.textContent="Izinkan notifikasi lewat pengaturan situs di browser."})};
  kirim();</script>';
  $rf=[]; foreach(fokusTugas(3) as $ft) { $sd=$ft['deadline_epoch']-time();
    $rf[]=[e($ft['judul']).'<br><small>'.e($ft['nama']).'</small>',date('d-m-Y H:i',$ft['deadline_epoch']),$sd<0?'<b class=Tinggi>Terlambat</b>':($sd<86400?ceil($sd/3600).' jam':ceil($sd/86400).' hari'),badgePr($ft['prioritas']),'<b>'.$ft['skor'].'</b> · '.saranSkor($ft['skor'])]; }
  echo '<h2>Fokus pengerjaan</h2>'.table(['Tugas','Deadline','Sisa','Prioritas','Skor · Saran'],$rf,'Tidak ada tugas yang perlu dikerjakan.').'<p><small>Skor = urgensi deadline (10-100) + bobot prioritas (0/15/30). <a href="?p=tugas&urut=skor">Lihat semua tugas urut skor</a></small></p>';
  $rows=[]; foreach(all("SELECT j.*,m.nama,s.status FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id LEFT JOIN absensi s ON s.jadwal_id=j.id AND s.tanggal=? WHERE m.mahasiswa_id=? AND j.hari=? ORDER BY j.jam_mulai",date('Y-m-d'),$uid,date('N')) as $j) {
    $o="<form method=post class='aksi pilih'><input type=hidden name=t value='{$_SESSION['t']}'><input type=hidden name=aksi value=absen><input type=hidden name=id value={$j['id']}>";
    foreach(['hadir','izin','sakit','alpa'] as $v) $o.="<button name=status value=$v".($j['status']==$v?' class=on aria-pressed=true':'').">$v</button>";
    $rows[]=[substr($j['jam_mulai'],0,5).' - '.substr($j['jam_selesai'],0,5),e($j['nama']),e($j['ruangan']),$o.'</form>'];
  }
  echo '<h2>Kuliah hari ini</h2>'.table(['Jam','Mata kuliah','Ruang','Absensi'],$rows,'Tidak ada kuliah hari ini.');
  $rows=[]; foreach(all("SELECT t.*,m.nama FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND t.status='belum' AND t.deadline_epoch<=? ORDER BY t.deadline_epoch",$uid,time()+604800) as $t) { $d=$t['deadline_epoch']-time(); $rows[]=[e($t['judul']),e($t['nama']),date('d-m-Y H:i',$t['deadline_epoch']),$d<0?'<b class=Tinggi>Terlambat</b>':($d<86400?ceil($d/3600).' jam':ceil($d/86400).' hari')]; }
  foreach(all("SELECT t.judul,t.deadline_epoch,k.nama kelompok FROM tugas_kelompok t JOIN kelompok_belajar k ON k.id=t.kelompok_id JOIN anggota_kelompok a ON a.kelompok_id=k.id AND a.mahasiswa_id=? WHERE t.status='belum' AND t.deadline_epoch<=? ORDER BY t.deadline_epoch",$uid,time()+604800) as $t) {
    $d=(int)$t['deadline_epoch']-time();
    $rows[]=[e($t['judul']),'Kelompok · '.e($t['kelompok']),date('d-m-Y H:i',(int)$t['deadline_epoch']),$d<0?'<b class=Tinggi>Terlambat</b>':($d<86400?ceil($d/3600).' jam':ceil($d/86400).' hari')];
  }
  echo '<h2>Tugas 7 hari ke depan dan terlambat</h2>'.table(['Tugas','Mata kuliah / kelompok','Deadline','Sisa'],$rows,'Tidak ada tugas mendesak.');
}
elseif($page==='notifikasi') {
  $items=all("SELECT id,kategori,pesan,dibuat_epoch,dibaca_epoch FROM riwayat_notifikasi WHERE mahasiswa_id=? ORDER BY dibuat_epoch DESC,id DESC LIMIT 200",$uid);
  $rows=[];
  foreach($items as $item) {
    $status=$item['dibaca_epoch']===null?'Baru':'Dibaca';
    $aksiNotif=$item['dibaca_epoch']===null
      ?form('notifikasi_baca','<input type=hidden name=id value='.(int)$item['id'].'>','Tandai dibaca','aksi')
      :'—';
    $rows[]=[e(ucfirst($item['kategori'])),e($item['pesan']),date('d-m-Y H:i',(int)$item['dibuat_epoch']),$status,$aksiNotif];
  }
  echo '<h2>Riwayat notifikasi</h2><p>Pengingat jadwal belajar, deadline tugas, agenda, dan pembagian tugas kelompok yang sudah terdeteksi.</p>';
  if($notifBelumDibaca) echo form('notifikasi_baca_semua','','Tandai semua dibaca','aksi');
  echo table(['Jenis','Notifikasi','Waktu','Status','Aksi'],$rows,'Belum ada riwayat pengingat. Notifikasi tercatat saat aplikasi dibuka ketika pengingat aktif.');
}
elseif($page==='pengingat') {
  $pesanAwal=$pengingatAktif
    ?implode("\n",array_map(fn($item)=>'• '.$item['text'],$pengingatAktif))
    :'Contoh: Tugas Pemrograman Web akan dikumpulkan besok pukul 23.59.';
  echo '<h2>Simulasi pengingat</h2><p>Pratinjau tidak mengirim pesan. Pengiriman WhatsApp sungguhan hanya dilakukan setelah kamu mengisi nomor, menyetujui konfirmasi, lalu menekan tombol kirim pesan uji.</p>';
  echo '<section class="visual-card reminder-simulation"><div class=visual-heading><div><h3>Pesan pengingat</h3><p>Gunakan pengingat aktif saat ini atau ubah teks untuk mencoba formatnya.</p></div></div>';
  echo '<label>Format pesan<select id=reminder-channel><option value=whatsapp>WhatsApp</option><option value=email>Email / Gmail</option></select></label>';
  echo '<label>Isi pengingat<textarea id=reminder-message rows=6 maxlength=2000>'.e($pesanAwal).'</textarea></label>';
  echo '<button type=button id=preview-reminder>Perbarui simulasi</button><pre id=reminder-preview class=reminder-preview aria-live=polite></pre></section>';
  echo '<section class=visual-card><div class=visual-heading><div><h3>Kirim pesan uji ke WhatsApp</h3><p>Ini mengirim pesan sungguhan lewat Fonnte, maksimal 3 kali per nomor per jam. Gunakan hanya nomor milikmu atau yang memberi izin.</p></div></div>';
  echo '<form class=baris id=whatsapp-test-form method=post><input type=hidden name=t value="'.e($_SESSION['t']).'"><input type=hidden name=aksi value=send_whatsapp_test><label>Nomor WhatsApp tujuan<input id=wa-test-phone name=wa_phone type=tel maxlength=20 value="'.e($me['whatsapp'] ?? '').'" required placeholder="+6281234567890"></label><input type=hidden id=wa-test-message name=message value="'.e($pesanAwal).'"><label class=wa-test-consent><input type=checkbox name=consent value=1 required> Saya punya izin mengirim satu pesan uji ke nomor ini.</label><button>Kirim pesan uji via Fonnte</button></form>';
  echo '<p class=alarm-hint>API key dibaca dari environment <code>FONNTE_TOKEN</code>; key tidak disimpan di database atau arsip proyek.</p></section>';
  echo '<section class=visual-card><div class=visual-heading><div><h3>Chatbot AI WhatsApp / Gmail</h3><p>Uji contoh percakapan bergaya WhatsApp atau email lewat asisten AI Taskora. Ini simulasi di aplikasi; chatbot belum menerima atau membalas pesan dari akun WhatsApp/Gmail.</p></div></div>';
  if($chatbotTersedia)
    echo '<button type=button id=ask-reminder-ai>Buka chatbot AI untuk menyusun balasan</button><p class=alarm-hint>Asisten AI memakai data Taskora yang sama seperti chatbot di menu lain. Tidak ada pesan eksternal yang dikirim.</p>';
  else echo '<p class=pesan>Chatbot AI belum tersedia pada instalasi ini.</p>';
  echo '</section>';
}
elseif($page==='kelompok') {
  echo '<h2>Kelompok belajar</h2><p>Buat kelompok, tambahkan akun teman menggunakan NIM lama, email, atau nomor telepon, lalu bagikan tugas dengan penanggung jawab dan deadline.</p>';
  echo lipat('Buat kelompok baru',form('buat_kelompok',input('Nama kelompok','nama_kelompok'),'Buat kelompok'));
  $kelompokSaya=all("SELECT k.*,a.peran,(SELECT COUNT(*) FROM anggota_kelompok x WHERE x.kelompok_id=k.id) jumlah_anggota FROM kelompok_belajar k JOIN anggota_kelompok a ON a.kelompok_id=k.id WHERE a.mahasiswa_id=? ORDER BY k.nama",$uid);
  if(!$kelompokSaya) echo '<p class=kosong>Kamu belum tergabung dalam kelompok. Buat kelompok untuk mulai membagi tugas.</p>';
  foreach($kelompokSaya as $kelompok) {
    $kid=(int)$kelompok['id']; $pemilik=(int)$kelompok['pemilik_id']===$uid;
    $anggota=all("SELECT m.id,m.nim,m.nama,a.peran FROM anggota_kelompok a JOIN mahasiswa m ON m.id=a.mahasiswa_id WHERE a.kelompok_id=? ORDER BY a.peran DESC,m.nama",$kid);
    $pilihan='<option value="">Pilih anggota';
    $barisAnggota=[];
    foreach($anggota as $a) {
      $aid=(int)$a['id'];
      $pilihan.='<option value='.$aid.'>'.e($a['nama']).' · '.e($a['nim'] ?: 'tanpa NIM');
      $keluarkan=$pemilik&&$a['peran']==='anggota'
        ?form('hapus_anggota_kelompok','<input type=hidden name=kelompok_id value='.$kid.'><input type=hidden name=anggota_id value='.$aid.'>','Keluarkan','aksi hapus')
        :'—';
      $barisAnggota[]=[e($a['nama']),e($a['nim'] ?: '—'),$a['peran']==='pemilik'?'Pemilik':'Anggota',$keluarkan];
    }
    $kelolaAnggota=$pemilik
      ?form('tambah_anggota_kelompok','<input type=hidden name=kelompok_id value='.$kid.'><label>NIM, email, atau nomor WhatsApp akun anggota<input name=identitas_anggota maxlength=254 required placeholder="NIM lama, email, atau +628..."></label>','Tambahkan anggota')
      :'';
    $kelolaTugas='';
    if($pemilik) $kelolaTugas=lipat('Bagikan tugas',form('tugas_kelompok',
      '<input type=hidden name=kelompok_id value='.$kid.'>'.input('Judul tugas','judul').input('Deskripsi','deskripsi','text','',false).
      input('Deadline','deadline','datetime-local').'<label>Penanggung jawab<select name=ditugaskan_ke required>'.$pilihan.'</select></label>',
      'Bagikan tugas'));
    $tugasKelompok=all("SELECT t.*,m.nama penanggung_jawab FROM tugas_kelompok t JOIN mahasiswa m ON m.id=t.ditugaskan_ke WHERE t.kelompok_id=? ORDER BY t.status,t.deadline_epoch",$kid);
    $barisTugas=[];
    foreach($tugasKelompok as $t) {
      $tid=(int)$t['id']; $ditugaskan=(int)$t['ditugaskan_ke']; $selesai=$t['status']==='selesai';
      $status=$selesai?'Selesai':((int)$t['deadline_epoch']<time()?'<span class=Tinggi>Terlambat</span>':'Belum selesai');
      $aksiSelesai=!$selesai&&($pemilik||$ditugaskan===$uid)
        ?form('selesai_tugas_kelompok','<input type=hidden name=id value='.$tid.'>','Selesai','aksi')
        :'—';
      $aksiHapus=$pemilik?hapus('hapus_tugas_kelompok',$tid):'—';
      $barisTugas[]=[e($t['judul']).($t['deskripsi']!==''?'<br><small>'.e($t['deskripsi']).'</small>':''),e($t['penanggung_jawab']),date('d-m-Y H:i',(int)$t['deadline_epoch']),$status,$aksiSelesai,$aksiHapus];
    }
    echo '<section class="group-panel"><div class=visual-heading><div><h2>'.e($kelompok['nama']).'</h2><p>'.(int)$kelompok['jumlah_anggota'].' anggota · '.($pemilik?'Kamu pemilik':'Kelompok bersama').'</p></div>'.($pemilik?hapus('hapus_kelompok',$kid):'').'</div>';
    echo $kelolaAnggota.'<h3>Anggota kelompok</h3>'.table(['Nama','NIM','Peran','Aksi'],$barisAnggota,'Belum ada anggota.');
    echo $kelolaTugas.'<h3>Pembagian tugas &amp; deadline</h3>'.table(['Tugas','Penanggung jawab','Deadline','Status','Aksi',''],$barisTugas,'Belum ada tugas kelompok.');
    echo '</section>';
  }
}
elseif($page=='mk') {
  echo lipat('Tambah mata kuliah',form('mk',input('Kode','kode').input('Nama','nama').input('Dosen','dosen','text','',false),'Tambah'));
  echo '<h2>Semester ini</h2><div class=kartu>';
  $info=array_column(rekap(),null,'id');
  foreach($mk as $m) { $x=$info[$m['id']];
    echo '<article><h3>'.e($m['nama']).'</h3><p>'.e($m['dosen']).'</p><small>'.e($m['kode']).'</small><div class=bar><i style="width:'.($x['total']?round(100*$x['hadir']/$x['total']):0).'%"></i></div><p>Hadir '.$x['hadir'].'/'.$x['total'].', tugas aktif '.$x['aktif'].'</p>'.hapus('hapus_mk',$m['id']).'</article>';
  }
  echo '</div>'.form('muat_matkul','','Muat ulang mata kuliah &amp; jadwal KRS 20261','aksi');
}
elseif($page=='jadwal') {
  $kelasAktif=(string)($me['kelas_krs'] ?? 'B'); $kelasOptions='';
  foreach(['A','B','C','D'] as $kelas) $kelasOptions.="<option value=$kelas".($kelas===$kelasAktif?' selected':'').">Kelas $kelas";
  echo '<h2>Kelas KRS semester 20261</h2><p>Jadwal KRS akan disesuaikan dengan kelas yang dipilih. Jadwal yang ditambahkan manual tidak berubah.</p>'.
    form('pilih_kelas_krs',"<label>Pilih kelas<select name=kelas_krs>$kelasOptions</select></label>",'Terapkan jadwal');
  $o=''; foreach(HARI as $n=>$h) $o.="<option value=$n>$h";
  echo lipat('Tambah jadwal',form('jadwal',pilihMk()."<label>Hari<select name=hari>$o</select></label>".input('Mulai','mulai','time').input('Selesai','selesai','time').input('Ruangan','ruang','text','',false),'Tambah'));
  $rows=[]; foreach(all("SELECT j.*,m.nama FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.mahasiswa_id=? ORDER BY j.hari,j.jam_mulai",$uid) as $j) $rows[]=[HARI[$j['hari']],substr($j['jam_mulai'],0,5).' - '.substr($j['jam_selesai'],0,5),e($j['nama']),e($j['ruangan']),$j['krs_kelas']?'KRS '.$j['krs_kelas']:'Manual',hapus('hapus_jadwal',$j['id'])];
  echo '<h2>Peta minggu ini</h2><div class=minggu>';
  foreach(HARI as $n=>$h) { echo '<div'.($n==date('N')?' class=kini':'')."><b>$h</b>";
    foreach(all("SELECT m.nama,j.jam_mulai,j.ruangan FROM jadwal_kuliah j JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.mahasiswa_id=? AND j.hari=? ORDER BY j.jam_mulai",$uid,$n) as $j) echo '<p>'.substr($j['jam_mulai'],0,5).'<br>'.e($j['nama']).'<br><small>'.e($j['ruangan']).'</small></p>';
    echo '</div>'; }
  echo '</div><h2>Daftar jadwal</h2>'.table(['Hari','Jam','Mata kuliah','Ruang','Sumber / kelas',''],$rows,'Belum ada jadwal.');
}
elseif($page=='tugas') {
  echo lipat('Tambah tugas',form('tugas',pilihMk().input('Judul','judul').input('Deskripsi','deskripsi','text','',false).input('Deadline','deadline','datetime-local').'<label>Prioritas<select name=prioritas><option value=1>Rendah<option value=2 selected>Sedang<option value=3>Tinggi</select></label>','Tambah'));
  echo '<section class=task-alarm-panel id=taskAlarm><div class=visual-heading><div><h2>Alarm deadline</h2><p>Bar menunjukkan kedekatan deadline selama 7 hari terakhir. Alarm berbunyi pada H-1, H-1 jam, dan saat terlambat.</p></div></div><div class=alarm-controls><label>Suara alarm<select id=alarmSound><option value=chime>Chime lembut</option><option value=bell>Bel</option><option value=digital>Digital</option><option value=custom>Suara pilihan sendiri</option></select></label><label>Pilih file suara (audio, maks. 3 MB)<input id=alarmFile type=file accept="audio/*"></label><div class=alarm-actions><button type=button id=alarmEnable>Aktifkan alarm &amp; notifikasi</button><button type=button class=secondary-button id=alarmTest>Simulasikan alarm</button></div><p class=alarm-hint>Alarm berjalan saat halaman tugas terbuka. Notifikasi perlu izin browser; suara pilihan disimpan di browser ini.</p><small class=alarm-status id=alarmStatus role=status aria-live=polite>Uji suara kapan saja, atau aktifkan alarm deadline.</small></div></section>';
  $q=$_GET['q']??''; $q=is_string($q)?$q:'';
  $fp=$_GET['pr']??''; $fp=in_array($fp,['1','2','3'],true)?$fp:'';
  $urut=$_GET['urut']??'deadline'; $urut=in_array($urut,['deadline','prioritas','skor'],true)?$urut:'deadline';
  $opt=fn($v,$l,$cur)=>"<option value='$v'".($cur===$v?' selected':'').">$l";
  echo "<h2>Daftar tugas</h2><form class=baris><input type=hidden name=p value=tugas><label>Cari<input name=q aria-label='Cari tugas' value='".e($q)."' placeholder='Judul atau mata kuliah'></label>"
    ."<label>Prioritas<select name=pr>".$opt('','Semua',$fp).$opt('3','Tinggi',$fp).$opt('2','Sedang',$fp).$opt('1','Rendah',$fp)."</select></label>"
    ."<label>Urutkan<select name=urut>".$opt('deadline','Deadline terdekat',$urut).$opt('prioritas','Prioritas tertinggi',$urut).$opt('skor','Skor fokus (rekomendasi)',$urut)."</select></label><button>Terapkan</button></form>";
  $order=$urut=='prioritas'?'status,prioritas DESC,deadline_epoch':'status,deadline_epoch';
  $data=all("SELECT t.*,m.nama FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? AND (?='' OR LOCATE(?,t.judul)>0 OR LOCATE(?,t.deskripsi)>0 OR LOCATE(?,m.nama)>0) AND (?='' OR t.prioritas=?) ORDER BY $order",$uid,$q,$q,$q,$q,$fp,$fp);
  if($urut=='skor') usort($data,fn($a,$b)=>[$a['status']=='selesai',-skorTugas($a['deadline_epoch'],$a['prioritas']),$a['deadline_epoch']]<=>[$b['status']=='selesai',-skorTugas($b['deadline_epoch'],$b['prioritas']),$b['deadline_epoch']]);
  $rows=[]; foreach($data as $t) {
    $h="<input type=hidden name=id value={$t['id']}>"; $belum=$t['status']=='belum';
    $sk=skorTugas($t['deadline_epoch'],$t['prioritas']);
    $selPr="<select name=prioritas aria-label='Prioritas baru'>"; foreach([3=>'Tinggi',2=>'Sedang',1=>'Rendah'] as $v=>$l) $selPr.="<option value=$v".($t['prioritas']==$v?' selected':'').">$l"; $selPr.='</select>';
    $meter=$belum?'<div class=deadline-meter data-task-id="'.(int)$t['id'].'" data-title="'.e($t['judul']).'" data-deadline="'.(int)$t['deadline_epoch'].'" role=progressbar aria-label="Kedekatan deadline" aria-valuenow=0 aria-valuemin=0 aria-valuemax=100><span class=deadline-track><i class=deadline-fill></i></span><small class=deadline-label>Memuat…</small></div>':'<small class=deadline-complete>Tugas selesai</small>';
    $rows[]=[e($t['judul']).'<br><small>'.e($t['deskripsi']).'</small>'.$meter,e($t['nama']),date('d-m-Y H:i',$t['deadline_epoch']),!$belum?'Selesai':($t['deadline_epoch']<time()?'<b class=Tinggi>Terlambat</b>':'Belum'),
      badgePr($t['prioritas']).($belum?'<br><small>Skor '.$sk.' · '.saranSkor($sk).'</small>':''),
      ($belum?form('selesai',$h,'Selesai','aksi').form('deadline',$h."<input type=datetime-local name=deadline aria-label='Deadline baru' required>",'Ubah','aksi').form('prioritas',$h.$selPr,'Set','aksi'):'').hapus('hapus_tugas',$t['id'])];
  }
  echo table(['Tugas','Mata kuliah','Deadline','Status','Prioritas','Aksi'],$rows,'Tidak ada tugas.');
  $tugasKelompok=all("SELECT t.*,k.nama kelompok,k.pemilik_id,m.nama penanggung_jawab
      FROM tugas_kelompok t JOIN kelompok_belajar k ON k.id=t.kelompok_id
      JOIN anggota_kelompok a ON a.kelompok_id=k.id AND a.mahasiswa_id=?
      JOIN mahasiswa m ON m.id=t.ditugaskan_ke
      ORDER BY t.status,t.deadline_epoch",$uid);
  $barisKelompok=[];
  foreach($tugasKelompok as $t) {
    $tid=(int)$t['id']; $selesai=$t['status']==='selesai'; $ditugaskan=(int)$t['ditugaskan_ke'];
    $judul='['.$t['kelompok'].'] '.$t['judul'];
    $meter=$selesai?'<small class=deadline-complete>Tugas selesai</small>':
      '<div class=deadline-meter data-task-id="kelompok-'.$tid.'" data-title="'.e($judul).'" data-deadline="'.(int)$t['deadline_epoch'].'" role=progressbar aria-label="Kedekatan deadline tugas kelompok" aria-valuenow=0 aria-valuemin=0 aria-valuemax=100><span class=deadline-track><i class=deadline-fill></i></span><small class=deadline-label>Memuat…</small></div>';
    $aksiSelesai=!$selesai&&($ditugaskan===$uid||(int)$t['pemilik_id']===$uid)
      ?form('selesai_tugas_kelompok','<input type=hidden name=id value='.$tid.'>','Selesai','aksi')
      :'—';
    $barisKelompok[]=[e($t['judul']).($t['deskripsi']!==''?'<br><small>'.e($t['deskripsi']).'</small>':'' ).$meter,
      e($t['kelompok']),e($t['penanggung_jawab']),date('d-m-Y H:i',(int)$t['deadline_epoch']),
      $selesai?'Selesai':((int)$t['deadline_epoch']<time()?'<span class=Tinggi>Terlambat</span>':'Belum selesai'),$aksiSelesai];
  }
  echo '<h2>Tugas kelompok &amp; pembagian deadline</h2><p>Deadline kelompok ikut dipantau alarm browser saat halaman tugas ini terbuka.</p>'.
    table(['Tugas','Kelompok','Penanggung jawab','Deadline','Status','Aksi'],$barisKelompok,'Belum ada tugas dari kelompok.');
}
elseif($page=='kalender') {
  halamanKalender();
}
elseif($page==='inovasi') {
  renderInovasi($uid);
}
elseif($page=='fokus') {
  $istirahat=($_GET['istirahat']??'')==='1';
  $mulaiForm='<form id=pomoFinish method=post hidden><input type=hidden name=t value="'.e($_SESSION['t']).'"><input type=hidden name=aksi value=simpan_fokus><input id=pomoStarted name=mulai_epoch type=hidden></form>';
  echo '<section class=pomo-panel><span class=stat-label>'.($istirahat?'Jeda singkat':'Mode fokus').'</span><h2 id=pomoTitle>'.($istirahat?'Waktu istirahat':'Pomodoro 25 / 5').'</h2><strong id=pomoClock>'.($istirahat?'05:00':'25:00').'</strong><p id=pomoStatus aria-live=polite>'.($istirahat?'Ambil jeda sejenak, lalu kembali belajar.':'Satu sesi fokus selama 25 menit, dilanjutkan istirahat 5 menit.').'</p><div class=pomo-actions><button type=button id=pomoStart>'.($istirahat?'Mulai istirahat 5 menit':'Mulai fokus 25 menit').'</button><button type=button id=pomoPause hidden>Jeda</button><button type=button id=pomoReset hidden>Atur ulang</button></div></section>'.$mulaiForm;
  $sessions=all("SELECT mulai_epoch,durasi_detik,status FROM sesi_fokus WHERE mahasiswa_id=? ORDER BY mulai_epoch DESC LIMIT 20",$uid);
  $total=all("SELECT COALESCE(SUM(durasi_detik),0) total,COUNT(*) jumlah FROM sesi_fokus WHERE mahasiswa_id=?",$uid)[0];
  echo '<div class=kartu><div class=stat-card><span class=stat-label>Total waktu fokus</span><strong>'.floor((int)$total['total']/3600).'j '.floor(((int)$total['total']%3600)/60).'m</strong><small>'.(int)$total['jumlah'].' sesi tercatat</small></div><div class=stat-card><span class=stat-label>Siklus</span><strong>25 / 5</strong><small>Fokus / istirahat (menit)</small></div></div>';
  $rows=[]; foreach($sessions as $s) $rows[]=[date('d-m-Y H:i',(int)$s['mulai_epoch']),number_format((int)$s['durasi_detik']/60,0).' menit',$s['status']==='selesai'?'Selesai':'Dihentikan'];
  echo '<h2>Riwayat fokus</h2>'.table(['Mulai','Durasi','Status'],$rows,'Sesi fokus yang selesai akan muncul di sini.');
  $fase=$istirahat?'istirahat':'fokus';
  echo '<script>(()=>{const fase='.json_encode($fase).',clock=document.getElementById("pomoClock"),status=document.getElementById("pomoStatus"),start=document.getElementById("pomoStart"),pause=document.getElementById("pomoPause"),reset=document.getElementById("pomoReset");let s=fase==="istirahat"?300:1500,deadline=0,started=0,timer=null,running=false;function paint(){clock.textContent=String(Math.floor(s/60)).padStart(2,"0")+":"+String(s%60).padStart(2,"0")}function stop(){if(timer)clearInterval(timer);timer=null;running=false;pause.hidden=true;start.hidden=false;reset.hidden=false}function selesai(){stop();if(fase==="fokus"){document.getElementById("pomoStarted").value=String(started);document.getElementById("pomoFinish").submit()}else{status.textContent="Istirahat selesai. Siap kembali fokus?";start.textContent="Mulai fokus 25 menit";start.onclick=()=>location.href="?p=fokus"}}start.onclick=()=>{if(fase==="fokus"&&!started)started=Math.floor(Date.now()/1000);deadline=Date.now()+s*1000;running=true;start.hidden=true;pause.hidden=false;reset.hidden=true;status.textContent=fase==="fokus"?"Fokus berjalan. Tutup gangguan dan kerjakan satu hal.":"Istirahat berjalan.";timer=setInterval(()=>{s=Math.max(0,Math.ceil((deadline-Date.now())/1000));paint();if(!s)selesai()},250)};pause.onclick=()=>{if(!running)return;s=Math.max(0,Math.ceil((deadline-Date.now())/1000));stop();status.textContent="Timer dijeda.";paint()};reset.onclick=()=>{s=fase==="istirahat"?300:1500;started=0;status.textContent="Timer diatur ulang.";paint();reset.hidden=true};paint()})();</script>';
}
elseif($page=='catatan') {
  echo lipat('Tambah catatan',form('catatan',pilihMk().input('Kategori','kategori','text','Umum').input('Tanggal catatan','tanggal','date',date('Y-m-d')).input('Catatan','isi').input('Tautan materi','link','url','',false),'Simpan'));
  $filterMk=(int)($_GET['mk']??0); $filterKategori=is_string($_GET['kategori']??null)?trim($_GET['kategori']):''; $filterTanggal=is_string($_GET['tanggal']??null)?$_GET['tanggal']:'';
  echo '<form method=get class=baris><input type=hidden name=p value=catatan><label>Mata kuliah<select name=mk><option value=0>Semua';
  foreach($mk as $m) echo '<option value='.(int)$m['id'].($filterMk===(int)$m['id']?' selected':'').'>'.e($m['nama']);
  echo '</select></label><label>Kategori<input name=kategori value="'.e($filterKategori).'" placeholder="Semua kategori"></label><label>Tanggal<input name=tanggal type=date value="'.e($filterTanggal).'"></label><button>Filter</button></form>';
  $rows=[]; foreach(all("SELECT c.*,m.nama FROM catatan c JOIN mata_kuliah m ON m.id=c.mk_id WHERE m.mahasiswa_id=? AND (?=0 OR c.mk_id=?) AND (?='' OR c.kategori=?) AND (?='' OR c.tanggal=?) ORDER BY c.tanggal DESC,c.dibuat DESC",
      $uid,$filterMk,$filterMk,$filterKategori,$filterKategori,$filterTanggal,$filterTanggal) as $n)
    $rows[]=[e($n['tanggal']??date('Y-m-d',(int)$n['dibuat'])),e($n['nama']),e($n['kategori']),e($n['isi']),$n['link']?'<a href="'.e($n['link']).'" target=_blank rel=noopener>Buka tautan</a>':'',hapus('hapus_catatan',$n['id'])];
  echo '<h2>Smart Notes</h2><p>Catatan tersusun menurut mata kuliah, kategori, dan tanggal. Lampiran disimpan sebagai tautan.</p>'.table(['Tanggal','Mata kuliah','Kategori','Catatan','Tautan',''],$rows,'Simpan catatan atau tautan materi pertamamu.');
}
elseif($page=='progres') {
  $nilai=[]; $target=[]; $rows=[];
  foreach($mk as $m) {
    $v=$m['nilai_terkini']===''||$m['nilai_terkini']===null?null:(float)$m['nilai_terkini'];
    $t=$m['target_nilai']===''||$m['target_nilai']===null?null:(float)$m['target_nilai'];
    if($v!==null) $nilai[]=$v;
    if($t!==null) $target[]=$t;
    $bar=$v===null?0:max(0,min(100,(int)round($v)));
    $fields='<input type=hidden name=id value='.(int)$m['id'].'><label>Nilai saat ini<input name=nilai type=number min=0 max=100 step=0.01 value="'.($v===null?'':e(number_format($v,2,'.',''))).'" placeholder="0-100"></label><label>Target nilai<input name=target type=number min=0 max=100 step=0.01 value="'.($t===null?'':e(number_format($t,2,'.',''))).'" placeholder="0-100"></label>';
    $rows[]=[e($m['nama']),$v===null?'Belum diisi':number_format($v,2).' / 100',$t===null?'Belum diatur':number_format($t,2).' / 100','<div class=bar role=progressbar aria-valuenow='.$bar.' aria-valuemin=0 aria-valuemax=100><i style="width:'.$bar.'%"></i></div>',form('nilai_mk',$fields,'Simpan','aksi')];
  }
  $r=rekap();
  echo '<h2>Academic Progress</h2><p>Masukkan nilai dan target secara manual. Kehadiran dan tugas dihitung dari aktivitas yang sudah tercatat.</p>';
  echo '<div class=kartu><div class=stat-card><span class=stat-label>Rata-rata nilai</span><strong>'.($nilai?number_format(array_sum($nilai)/count($nilai),1):'—').'</strong><small>'.count($nilai).' mata kuliah memiliki nilai</small></div><div class=stat-card><span class=stat-label>Rata-rata target</span><strong>'.($target?number_format(array_sum($target)/count($target),1):'—').'</strong><small>'.count($target).' target ditetapkan</small></div><div class=stat-card><span class=stat-label>Tugas selesai</span><strong>'.(int)array_sum(array_column($r,'selesai')).'</strong><small>dari semua mata kuliah</small></div><div class=stat-card><span class=stat-label>Kehadiran tercatat</span><strong>'.(int)array_sum(array_column($r,'hadir')).'</strong><small>pertemuan hadir</small></div></div>';
  echo table(['Mata kuliah','Nilai','Target','Progres nilai','Perbarui manual'],$rows,'Tambahkan mata kuliah untuk mulai memantau progres.');
}
elseif($page=='laporan') {
  $akhirTrend=date('Y-m-d'); $awalTrend=date('Y-m-d',strtotime('-29 days'));
  $awalEpoch=strtotime($awalTrend); $akhirEpoch=strtotime('+1 day',strtotime($akhirTrend));
  $fokusHarian=[];
  foreach(all("SELECT mulai_epoch,durasi_detik FROM sesi_fokus WHERE mahasiswa_id=? AND status='selesai' AND mulai_epoch>=? AND mulai_epoch<? ORDER BY mulai_epoch",$uid,$awalEpoch,$akhirEpoch) as $s) {
    $tanggal=date('Y-m-d',(int)$s['mulai_epoch']);
    $fokusHarian[$tanggal]=($fokusHarian[$tanggal]??0)+(int)$s['durasi_detik'];
  }
  $absensiHarian=[];
  foreach(all("SELECT a.tanggal,COUNT(*) total,SUM(a.status='hadir') hadir FROM absensi a JOIN jadwal_kuliah j ON j.id=a.jadwal_id JOIN mata_kuliah m ON m.id=j.mk_id WHERE m.mahasiswa_id=? AND a.tanggal>=? AND a.tanggal<=? GROUP BY a.tanggal",$uid,$awalTrend,$akhirTrend) as $a)
    $absensiHarian[$a['tanggal']]=(int)round(100*(int)$a['hadir']/max(1,(int)$a['total']));
  $tugasHarian=[];
  foreach(all("SELECT r.tanggal,SUM(r.tugas_selesai) selesai FROM riwayat_laporan r JOIN mata_kuliah m ON m.id=r.mk_id WHERE m.mahasiswa_id=? AND r.tanggal>=? AND r.tanggal<=? GROUP BY r.tanggal",$uid,$awalTrend,$akhirTrend) as $r)
    $tugasHarian[$r['tanggal']]=(int)$r['selesai'];
  $trenFokus=[]; $trenAbsensi=[]; $trenTugas=[];
  for($i=0;$i<30;$i++) {
    $epoch=strtotime('+'.$i.' days',$awalEpoch); $tanggal=date('Y-m-d',$epoch); $label=date('d/m',$epoch);
    $trenFokus[]=['date'=>$tanggal,'label'=>$label,'value'=>(int)round(($fokusHarian[$tanggal]??0)/60)];
    $trenAbsensi[]=['date'=>$tanggal,'label'=>$label,'value'=>$absensiHarian[$tanggal]??null];
    $trenTugas[]=['date'=>$tanggal,'label'=>$label,'value'=>$tugasHarian[$tanggal]??null];
  }
  echo '<h2>Grafik tren · 30 hari</h2><p>Waktu fokus dan kehadiran memakai aktivitas tercatat. Tren tugas memakai snapshot laporan harian.</p>'.
    '<div class=trend-grid>'.svgTren('tren-fokus','Waktu fokus harian',$trenFokus,'menit').
    svgTren('tren-absensi','Kehadiran harian',$trenAbsensi,'%').
    svgTren('tren-tugas','Tugas selesai pada snapshot',$trenTugas,'tugas').'</div>';
  $rows=[]; foreach(rekap() as $x) $rows[]=[e($x['nama']),"{$x['hadir']}/{$x['total']}",$x['sisa'],$x['aktif'],$x['lewat'],$x['selesai'],"<span class={$x['risiko']}>{$x['risiko']}</span>"];
  echo '<h2>Analisis risiko</h2>'.table(['Mata kuliah','Hadir','Sisa jatah','Tugas aktif','Terlambat','Selesai','Risiko'],$rows,'Belum ada mata kuliah.');
  $now=time(); $rows=[]; foreach(all("SELECT t.prioritas p,SUM(t.status='belum') aktif,SUM(t.status='belum' AND t.deadline_epoch<$now) lewat,SUM(t.status='selesai') selesai FROM tugas t JOIN mata_kuliah m ON m.id=t.mk_id WHERE m.mahasiswa_id=? GROUP BY t.prioritas ORDER BY t.prioritas DESC",$uid) as $x) $rows[]=[badgePr($x['p']),(int)$x['aktif'],(int)$x['lewat'],(int)$x['selesai']];
  echo '<h2>Tugas per prioritas</h2>'.table(['Prioritas','Aktif','Terlambat','Selesai'],$rows,'Belum ada tugas.');
  echo '<p>Sisa jatah memakai asumsi '.PERTEMUAN.' pertemuan. <a href="?csv=1" style="color:var(--teal)">Unduh CSV</a></p>'.form('snapshot','','Simpan snapshot hari ini','aksi');
  $rows=[]; foreach(all("SELECT r.*,m.nama FROM riwayat_laporan r JOIN mata_kuliah m ON m.id=r.mk_id WHERE m.mahasiswa_id=? ORDER BY r.tanggal DESC,m.nama LIMIT 30",$uid) as $r) $rows[]=[$r['tanggal'],e($r['nama']),"{$r['hadir']}/{$r['total_absen']}",$r['tugas_selesai'],$r['tugas_belum']];
  echo '<h2>Riwayat perkembangan</h2>'.table(['Tanggal','Mata kuliah','Hadir','Selesai','Belum'],$rows,'Belum ada snapshot.');
}
else {
  echo '<h2>Profil akun</h2><div class=profile-summary>'.avatarMarkup($me['avatar_gender'] ?? 'laki-laki',$me['foto_profil'] ?? '','profile-avatar').'<div><strong>'.e($me['nama']).'</strong><small>'.e(accountIdentifierLabel($me)).' · '.e(ucfirst($me['role'])).'</small></div></div>';
  echo '<form class="baris profile-form" method=post enctype=multipart/form-data><input type=hidden name=t value="'.e($_SESSION['t']).'"><input type=hidden name=aksi value=profil><label>Nama lengkap<input name=nama maxlength=150 value="'.e($me['nama']).'" required></label><label>Avatar default<select name=avatar_gender><option value=laki-laki'.(($me['avatar_gender'] ?? 'laki-laki')==='laki-laki'?' selected':'').'>Laki-laki<option value=perempuan'.(($me['avatar_gender'] ?? '')==='perempuan'?' selected':'').'>Perempuan</select></label><label>Foto sendiri (JPG, PNG, WebP · maks. 3 MB)<input id=profile-photo type=file name=foto_profil accept="image/jpeg,image/png,image/webp"><small id=avatar-crop-status role=status>Setelah memilih foto, kamu bisa menggeser dan memotongnya.</small></label><div id=avatar-crop class=crop-tool hidden><div class=crop-circle><canvas id=avatar-canvas width=256 height=256 aria-label="Pratinjau crop foto profil"></canvas></div><div class=crop-controls><label for=avatar-zoom>Perbesar/perkecil foto</label><input id=avatar-zoom type=range min=1 max=3 step=0.01 value=1><small>Geser foto di dalam lingkaran untuk mengatur posisi crop.</small><div class=crop-actions><button type=button id=avatar-cancel class=secondary-button>Batal</button><button type=button id=avatar-apply>Gunakan crop</button></div></div></div><label class=hapus-foto><input type=checkbox name=hapus_foto value=1> Hapus foto sendiri dan gunakan avatar default</label><button>Simpan profil</button></form>';
  echo '<h2>Ganti kata sandi</h2>'.form('ganti_sandi',input('Kata sandi lama','lama','password').input('Kata sandi baru','sandi','password').input('Ulangi kata sandi baru','ulang','password'),'Ganti');
  echo '<h2>Pengaturan pengingat</h2>'.form('atur',input('Menit sebelum kuliah','menit','number',$set['menit_kuliah']).input('Jam sebelum deadline','jam','number',$set['jam_tugas']).input('Jam kritis','kritis','number',$set['jam_kritis']).input('Ambang alpa','alpa','number',$set['ambang_alpa']).'<label>Pengingat aktif<input type=checkbox name=aktif'.($set['aktif']?' checked':'').'></label>','Simpan');
}
?>
</main>
<?php if($chatbotTersedia) chatbotWidget(); else echo '<p class="pesan">Asisten AI belum tersedia pada instalasi ini.</p>'; skripKalender(); ?>
<script>
const $=q=>document.querySelector(q),$$=q=>[...document.querySelectorAll(q)];
const reminderChannel=$('#reminder-channel'),reminderMessage=$('#reminder-message'),reminderPreview=$('#reminder-preview');
function renderReminderPreview(){
  if(!reminderChannel||!reminderMessage||!reminderPreview)return;
  const message=reminderMessage.value.trim()||'Belum ada isi pengingat.';
  reminderPreview.textContent=reminderChannel.value==='email'
    ?'Subjek: Pengingat dari Taskora\n\nHalo,\n\n'+message+'\n\nSemangat,\nTaskora'
    :'🔔 *Taskora — Pengingat*\n\n'+message+'\n\nBuka Taskora untuk detail lebih lanjut.';
}
if(reminderChannel&&reminderMessage){
  reminderChannel.addEventListener('change',renderReminderPreview);
  $('#preview-reminder')?.addEventListener('click',renderReminderPreview);
  reminderMessage.addEventListener('input',renderReminderPreview);
  renderReminderPreview();
}
const whatsappTestForm=$('#whatsapp-test-form');
if(whatsappTestForm){
  whatsappTestForm.addEventListener('submit',()=>{
    const messageField=$('#wa-test-message');
    if(messageField&&reminderMessage)messageField.value=reminderMessage.value.trim();
  });
}
$('#ask-reminder-ai')?.addEventListener('click',()=>{
  const channel=reminderChannel?.value==='email'?'Gmail/email':'WhatsApp';
  const message=(reminderMessage?.value.trim()||'pengingat kuliah atau tugas').slice(0,300);
  if(typeof window.taskoraOpenChatWithPrompt==='function')
    window.taskoraOpenChatWithPrompt('Bantu simulasikan balasan chatbot AI bergaya '+channel+' untuk pesan pengingat ini: '+message+'. Tulis satu balasan singkat dan ramah dalam bahasa Indonesia. Ini hanya draf simulasi, jangan mengirim pesan.');
});
const profilePhoto=$('#profile-photo');
if(profilePhoto){
  const cropPanel=$('#avatar-crop'),canvas=$('#avatar-canvas'),zoom=$('#avatar-zoom'),status=$('#avatar-crop-status');
  const context=canvas.getContext('2d',{alpha:false}),allowedTypes=['image/jpeg','image/png','image/webp'];
  let sourceImage=null,sourceUrl='',previewUrl='',offsetX=0,offsetY=0,drag=null,cropPending=false;
  const limit=(v,min,max)=>Math.max(min,Math.min(max,v));
  function drawCrop(){
    if(!sourceImage||!context)return;
    const side=canvas.width,scale=Math.max(side/sourceImage.naturalWidth,side/sourceImage.naturalHeight)*Number(zoom.value);
    const width=sourceImage.naturalWidth*scale,height=sourceImage.naturalHeight*scale;
    offsetX=limit(offsetX,-(width-side)/2,(width-side)/2);
    offsetY=limit(offsetY,-(height-side)/2,(height-side)/2);
    context.clearRect(0,0,side,side);
    context.drawImage(sourceImage,(side-width)/2+offsetX,(side-height)/2+offsetY,width,height);
  }
  function clearCrop(message){
    if(sourceUrl)URL.revokeObjectURL(sourceUrl);
    sourceUrl='';sourceImage=null;drag=null;cropPending=false;profilePhoto.value='';cropPanel.hidden=true;
    if(status)status.textContent=message||'';
  }
  profilePhoto.addEventListener('change',()=>{
    const file=profilePhoto.files&&profilePhoto.files[0];
    if(!file)return;
    if((file.type&&!allowedTypes.includes(file.type))||file.size>3*1024*1024){
      clearCrop('Pilih JPG, PNG, atau WebP dengan ukuran maksimal 3 MB.');return;
    }
    if(sourceUrl)URL.revokeObjectURL(sourceUrl);
    sourceUrl=URL.createObjectURL(file);const image=new Image();sourceImage=image;cropPending=true;
    cropPanel.hidden=false;status.textContent='Mengatur pratinjau foto…';
    image.onload=()=>{
      if(sourceImage!==image)return;
      if(image.naturalWidth>5000||image.naturalHeight>5000||image.naturalWidth*image.naturalHeight>16000000){
        clearCrop('Dimensi foto terlalu besar. Pilih foto yang lebih kecil.');return;
      }
      if(!context){clearCrop('Browser tidak dapat membuka editor crop.');return;}
      zoom.value='1';offsetX=0;offsetY=0;drawCrop();status.textContent='Geser foto di dalam lingkaran, lalu pilih Gunakan crop.';
    };
    image.onerror=()=>{if(sourceImage===image)clearCrop('Foto tidak dapat dibuka.');};
    image.src=sourceUrl;
  });
  zoom.addEventListener('input',drawCrop);
  canvas.addEventListener('pointerdown',event=>{
    if(!sourceImage)return;
    drag={x:event.clientX,y:event.clientY,offsetX,offsetY};canvas.setPointerCapture(event.pointerId);
  });
  canvas.addEventListener('pointermove',event=>{
    if(!drag)return;
    const rect=canvas.getBoundingClientRect(),factor=canvas.width/rect.width;
    offsetX=drag.offsetX+(event.clientX-drag.x)*factor;
    offsetY=drag.offsetY+(event.clientY-drag.y)*factor;drawCrop();
  });
  canvas.addEventListener('pointerup',()=>drag=null);
  canvas.addEventListener('pointercancel',()=>drag=null);
  $('#avatar-cancel').addEventListener('click',()=>clearCrop('Crop dibatalkan.'));
  $('#avatar-apply').addEventListener('click',()=>{
    if(!sourceImage||!context)return;
    if(typeof DataTransfer==='undefined'){status.textContent='Browser tidak mendukung crop foto. Coba browser versi terbaru.';return;}
    if(typeof canvas.toBlob!=='function'){status.textContent='Browser tidak mendukung crop foto. Coba browser versi terbaru.';return;}
    canvas.toBlob(blob=>{
      if(!blob){status.textContent='Gagal membuat hasil crop. Coba pilih foto lain.';return;}
      const transfer=new DataTransfer();
      transfer.items.add(new File([blob],'avatar-crop.jpg',{type:'image/jpeg'}));
      profilePhoto.files=transfer.files;cropPending=false;cropPanel.hidden=true;
      if(previewUrl)URL.revokeObjectURL(previewUrl);
      previewUrl=URL.createObjectURL(blob);
      document.querySelectorAll('.profile-avatar,.header-avatar').forEach(element=>{
        if(element.tagName==='IMG'){element.src=previewUrl;return;}
        const image=document.createElement('img');
        image.className=element.className.replace('avatar-default','').trim();
        image.src=previewUrl;image.alt='Foto profil';element.replaceWith(image);
      });
      status.textContent='Crop foto siap disimpan bersama profil.';
      if(sourceUrl)URL.revokeObjectURL(sourceUrl);sourceUrl='';sourceImage=null;
    },'image/jpeg',0.9);
  });
  profilePhoto.form.addEventListener('submit',event=>{
    if(cropPending){event.preventDefault();status.textContent='Selesaikan crop foto atau batalkan sebelum menyimpan profil.';cropPanel.hidden=false;}
  });
}
$('#tema').onclick=()=>{const d=document.documentElement,g=d.dataset.theme?d.dataset.theme==='dark':matchMedia('(prefers-color-scheme: dark)').matches;d.dataset.theme=g?'light':'dark';try{localStorage.setItem('tema',d.dataset.theme)}catch(e){}};
const root=document.documentElement,sidebarToggle=$('#sidebarToggle');
if(sidebarToggle){
  const collapsed=root.dataset.sidebar==='collapsed';
  sidebarToggle.setAttribute('aria-expanded',String(!collapsed));
  sidebarToggle.setAttribute('aria-label',collapsed?'Perluas sidebar':'Ciutkan sidebar');
  sidebarToggle.title=collapsed?'Perluas sidebar':'Ciutkan sidebar';
  sidebarToggle.onclick=()=>{
    const next=root.dataset.sidebar!=='collapsed';
    if(next)root.dataset.sidebar='collapsed';else delete root.dataset.sidebar;
    sidebarToggle.setAttribute('aria-expanded',String(!next));
    sidebarToggle.setAttribute('aria-label',next?'Perluas sidebar':'Ciutkan sidebar');
    sidebarToggle.title=next?'Perluas sidebar':'Ciutkan sidebar';
    try{localStorage.setItem('menu-samping',next?'ringkas':'luas')}catch(e){}
  };
}
const menuButton=$('#mobileMenuToggle'),drawerScrim=$('#drawerScrim'),drawerClose=$('#drawerClose'),mainMenu=$('#mainMenu');
function setDrawer(open,restoreFocus){
  document.body.classList.toggle('drawer-open',open);
  if(menuButton)menuButton.setAttribute('aria-expanded',String(open));
  if(menuButton)menuButton.setAttribute('aria-label',open?'Tutup menu':'Buka menu');
  if(open&&mainMenu){const first=mainMenu.querySelector('nav a');if(first)first.focus()}
  else if(restoreFocus&&menuButton)menuButton.focus();
}
if(menuButton)menuButton.addEventListener('click',()=>setDrawer(!document.body.classList.contains('drawer-open'),true));
if(drawerScrim)drawerScrim.addEventListener('click',()=>setDrawer(false,true));
if(drawerClose)drawerClose.addEventListener('click',()=>setDrawer(false,true));
if(mainMenu)mainMenu.querySelectorAll('nav a').forEach(a=>a.addEventListener('click',()=>{if(innerWidth<=760)setDrawer(false,false)}));
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&document.body.classList.contains('drawer-open'))setDrawer(false,true)});
window.addEventListener('resize',()=>{if(innerWidth>760&&document.body.classList.contains('drawer-open'))setDrawer(false,false)});
$$('table').forEach(t=>{const h=[...t.rows[0].cells].map(c=>c.textContent);[...t.rows].slice(1).forEach(r=>[...r.cells].forEach((c,i)=>c.dataset.l=h[i]))});
function hitung(){$$('[data-batas]').forEach(b=>{const m=Math.max(0,Math.floor((b.dataset.batas*1000-Date.now())/60000));b.textContent=m?`${Math.floor(m/1440)} hari ${Math.floor(m%1440/60)} jam ${m%60} menit lagi`:'Waktunya habis'})}hitung();setInterval(hitung,30000);
if(location.hash==='#tambah'){const d=$('details.tambah');if(d){d.open=true;d.querySelector('input,select').focus()}}
const hal=new URLSearchParams(location.search).get('p');
function saring(target,item,chip){if(!target||!item().length)return;const w=document.createElement('div');w.className='saring';w.innerHTML='<input type=search placeholder="Saring daftar" aria-label="Saring daftar">'+chip.map((c,i)=>`<button type=button${i?'':' class=on'}>${c}</button>`).join('');target.before(w);
const q=w.querySelector('input'),pakai=()=>{const f=w.querySelector('button.on')?.textContent;item().forEach(x=>x.hidden=!x.textContent.toLowerCase().includes(q.value.toLowerCase())||(f&&f!=='Semua'&&x.cells[3].textContent!==f))};
q.oninput=pakai;w.querySelectorAll('button').forEach(b=>b.onclick=()=>{w.querySelectorAll('button').forEach(x=>x.classList.toggle('on',x===b));pakai()})}
if(hal==='mk')saring($('.kartu'),()=>$$('.kartu article'),[]);
if(hal==='tugas')saring($('.gulir'),()=>$$('.gulir tr').slice(1),['Semua','Belum','Terlambat','Selesai']);
const taskAlarm=document.getElementById('taskAlarm');
if(taskAlarm){
  const soundSelect=document.getElementById('alarmSound'),soundFile=document.getElementById('alarmFile'),alarmStatus=document.getElementById('alarmStatus');
  const userScope=<?= json_encode((string)$uid) ?>,soundKey='pk-alarm-sound-v1',seenMemory=new Set();
  let audioContext=null,customAudioBuffer=null,lastSound='chime',monitoringEnabled=false;
  const setAlarmStatus=text=>{alarmStatus.textContent=text};
  function readSetting(key,fallback=''){try{return localStorage.getItem(key)||fallback}catch{return fallback}}
  function saveSetting(key,value){try{localStorage.setItem(key,value);return true}catch{setAlarmStatus('Penyimpanan browser tidak tersedia; pilihan hanya berlaku untuk sesi ini.');return false}}
  function openSoundDb(){
    return new Promise((resolve,reject)=>{
      if(!('indexedDB' in window)){reject(new Error('Browser tidak mendukung penyimpanan file suara.'));return}
      const request=indexedDB.open('pengingat-kuliah-alarm',1);
      request.onupgradeneeded=()=>{if(!request.result.objectStoreNames.contains('settings'))request.result.createObjectStore('settings')};
      request.onsuccess=()=>resolve(request.result);
      request.onerror=()=>reject(request.error||new Error('Penyimpanan suara gagal dibuka.'));
      request.onblocked=()=>reject(new Error('Tutup tab aplikasi lain lalu coba lagi.'));
    });
  }
  async function getCustomSound(){
    const db=await openSoundDb();
    return new Promise((resolve,reject)=>{
      const tx=db.transaction('settings','readonly'),request=tx.objectStore('settings').get('customSound');
      request.onsuccess=()=>{db.close();resolve(request.result||null)};
      request.onerror=()=>{db.close();reject(request.error||new Error('File suara tidak dapat dibaca.'))};
    });
  }
  async function saveCustomSound(blob){
    const db=await openSoundDb();
    return new Promise((resolve,reject)=>{
      const tx=db.transaction('settings','readwrite');
      tx.objectStore('settings').put(blob,'customSound');
      tx.oncomplete=()=>{db.close();resolve()};
      tx.onerror=()=>{db.close();reject(tx.error||new Error('File suara tidak dapat disimpan.'))};
      tx.onabort=()=>{db.close();reject(tx.error||new Error('Penyimpanan file suara dibatalkan.'))};
    });
  }
  async function audioCtx(){
    const AudioContextClass=window.AudioContext||window.webkitAudioContext;
    if(!AudioContextClass)throw new Error('Browser tidak mendukung pemutar suara.');
    if(!audioContext)audioContext=new AudioContextClass();
    if(audioContext.state==='suspended')await audioContext.resume();
    return audioContext;
  }
  async function playAlarmSound(){
    const ctx=await audioCtx();
    if(soundSelect.value==='custom'){
      const blob=await getCustomSound();
      if(!blob)throw new Error('Pilih file suara sendiri terlebih dahulu.');
      try{customAudioBuffer=customAudioBuffer||await ctx.decodeAudioData(await blob.arrayBuffer())}
      catch(error){throw new Error('File suara tidak didukung browser ini.')}
      const source=ctx.createBufferSource();source.buffer=customAudioBuffer;source.connect(ctx.destination);source.start();
      return;
    }
    const tones={chime:[1047,784],bell:[659,784,1047],digital:[988,988,1319]}[soundSelect.value]||[1047,784];
    tones.forEach((frequency,index)=>{
      const start=ctx.currentTime+index*.24,oscillator=ctx.createOscillator(),gain=ctx.createGain();
      oscillator.type='sine';oscillator.frequency.setValueAtTime(frequency,start);
      gain.gain.setValueAtTime(.001,start);gain.gain.exponentialRampToValueAtTime(.12,start+.02);gain.gain.exponentialRampToValueAtTime(.001,start+.2);
      oscillator.connect(gain);gain.connect(ctx.destination);oscillator.start(start);oscillator.stop(start+.21);
    });
  }
  const customOption=soundSelect.querySelector('option[value=custom]');
  (async()=>{
    const saved=readSetting(soundKey,'chime');let soundError='';
    try{const blob=await getCustomSound();customOption.disabled=!blob;if(saved==='custom'&&!blob){soundSelect.value='chime';saveSetting(soundKey,'chime')}else if(['chime','bell','digital','custom'].includes(saved))soundSelect.value=saved}
    catch(error){customOption.disabled=true;if(saved==='custom')soundSelect.value='chime';soundError=error.message}
    lastSound=soundSelect.value;
    setAlarmStatus(soundError||'Pilih suara, lalu aktifkan alarm. Simulasi bisa dijalankan kapan saja.');
  })();
  soundSelect.addEventListener('change',async()=>{
    if(soundSelect.value==='custom'){
      try{if(!await getCustomSound())throw new Error('Unggah file suara sendiri terlebih dahulu.')}
      catch(error){setAlarmStatus(error.message);soundSelect.value=lastSound;return}
    }
    lastSound=soundSelect.value;
    setAlarmStatus((saveSetting(soundKey,lastSound)?'Suara alarm: ':'Pilihan tidak tersimpan lintas sesi; suara aktif: ')+soundSelect.options[soundSelect.selectedIndex].text+'.');
  });
  soundFile.addEventListener('change',async()=>{
    const file=soundFile.files&&soundFile.files[0];if(!file)return;
    if(!file.type.startsWith('audio/')||file.size>3*1024*1024){setAlarmStatus('Pilih file audio yang didukung, maksimal 3 MB.');soundFile.value='';return}
    try{await saveCustomSound(file);customAudioBuffer=null;customOption.disabled=false;soundSelect.value='custom';lastSound='custom';const persisted=saveSetting(soundKey,'custom');setAlarmStatus(persisted?'Suara pilihan tersimpan di browser ini. Klik Simulasikan alarm untuk mengujinya.':'Suara tersimpan untuk sesi ini saja. Klik Simulasikan alarm untuk mengujinya.')}
    catch(error){setAlarmStatus(error.message)}
  });
  document.getElementById('alarmTest').addEventListener('click',async()=>{
    try{await playAlarmSound();if('Notification' in window&&Notification.permission==='granted')new Notification('Simulasi alarm deadline',{body:'Ini hanya tes suara dan notifikasi.',icon:'taskora-mark.png'});setAlarmStatus('Simulasi alarm berhasil diputar.')}
    catch(error){setAlarmStatus('Simulasi gagal: '+error.message)}
  });
  function checkDeadlineBars(){
    const now=Date.now()/1000,windowSeconds=7*86400;
    document.querySelectorAll('.deadline-meter').forEach(meter=>{
      const remaining=Number(meter.dataset.deadline)-now;
      const percent=remaining<=0?100:Math.max(0,Math.min(100,Math.round((windowSeconds-remaining)*100/windowSeconds)));
      const fill=meter.querySelector('.deadline-fill'),label=meter.querySelector('.deadline-label');
      fill.style.width=percent+'%';meter.setAttribute('aria-valuenow',String(percent));
      meter.classList.toggle('is-soon',remaining<=86400&&remaining>3600);
      meter.classList.toggle('is-critical',remaining<=3600&&remaining>0);
      meter.classList.toggle('is-overdue',remaining<=0);
      if(remaining<=0)label.textContent='Terlambat';
      else if(remaining>windowSeconds)label.textContent='Lebih dari 7 hari';
      else{
        const days=Math.floor(remaining/86400),hours=Math.floor(remaining%86400/3600),minutes=Math.max(1,Math.ceil(remaining%3600/60));
        label.textContent='Sisa '+(days?days+' hari'+(hours?' '+hours+' jam':''):hours?hours+' jam '+minutes+' menit':minutes+' menit');
      }
    });
  }
  function checkDeadlineAlarms(){
    if(!monitoringEnabled||!('Notification' in window)||Notification.permission!=='granted')return;
    const now=Date.now()/1000,alerts=[];
    document.querySelectorAll('.deadline-meter').forEach(meter=>{
      const remaining=Number(meter.dataset.deadline)-now;
      const stage=remaining<=0?'overdue':remaining<=3600?'1-hour':remaining<=86400?'24-hour':'';
      if(!stage)return;
      const key=meter.dataset.taskId+':'+meter.dataset.deadline+':'+stage,storageKey='pk-alarm-seen:'+userScope+':'+key;
      if(seenMemory.has(key)||readSetting(storageKey)==='1')return;
      seenMemory.add(key);saveSetting(storageKey,'1');alerts.push({meter,stage});
    });
    if(!alerts.length)return;
    alerts.forEach(({meter,stage})=>{
      const detail=stage==='overdue'?'Deadline sudah terlewat.':stage==='1-hour'?'Deadline kurang dari satu jam lagi.':'Deadline kurang dari satu hari lagi.';
      try{new Notification('Pengingat deadline: '+meter.dataset.title,{body:detail,icon:'taskora-mark.png',tag:'deadline-'+userScope+'-'+meter.dataset.taskId})}catch(error){setAlarmStatus('Browser gagal menampilkan notifikasi: '+error.message)}
    });
    playAlarmSound().catch(error=>setAlarmStatus('Notifikasi muncul, tetapi suara gagal: '+error.message));
  }
  document.getElementById('alarmEnable').addEventListener('click',async()=>{
    if(!('Notification' in window)){setAlarmStatus('Browser ini tidak mendukung notifikasi.');return}
    try{
      let audioError='';
      try{await audioCtx()}catch(error){audioError=error.message}
      const permission=Notification.permission==='default'?await Notification.requestPermission():Notification.permission;
      if(permission!=='granted'){setAlarmStatus('Izin notifikasi belum diberikan. Aktifkan izin situs di pengaturan browser.');return}
      monitoringEnabled=true;
      setAlarmStatus(audioError?'Notifikasi aktif, tetapi audio tidak tersedia: '+audioError:'Alarm aktif. Halaman tugas harus tetap terbuka untuk memantau deadline.');
      checkDeadlineAlarms();
    }catch(error){setAlarmStatus('Gagal mengaktifkan notifikasi: '+error.message)}
  });
  checkDeadlineBars();checkDeadlineAlarms();setInterval(()=>{checkDeadlineBars();checkDeadlineAlarms()},30000);
}
</script><script>
(()=>{
  document.querySelectorAll('p.pesan').forEach(p=>{
    const x=document.createElement('button');x.type='button';x.className='pesan-tutup';x.setAttribute('aria-label','Tutup pesan');x.textContent='×';
    const tutup=()=>{p.classList.add('keluar');setTimeout(()=>p.remove(),250)};
    x.onclick=tutup;p.append(x);
    if(!p.classList.contains('salah'))setTimeout(tutup,7000);
  });
  document.addEventListener('submit',e=>{
    const f=e.target;
    if(e.defaultPrevented||!f.matches||f.method!=='post'||f.dataset.terkirim)return;
    const b=e.submitter||f.querySelector('button:not([type=button])');
    if(!b)return;
    f.dataset.terkirim='1';
    setTimeout(()=>{f.querySelectorAll('button:not([type=button])').forEach(t=>{t.disabled=true});b.setAttribute('aria-busy','true')},0);
  });
  addEventListener('pageshow',ev=>{if(ev.persisted)document.querySelectorAll('form[data-terkirim]').forEach(f=>{delete f.dataset.terkirim;f.querySelectorAll('button').forEach(t=>{t.disabled=false;t.removeAttribute('aria-busy')})})});
})();
</script><script src="focus-shield.js"></script><?php if($page=='hari'): ?><script>setTimeout(function r(){const a=document.activeElement;if(window.chatAktif||document.hidden||(a&&/INPUT|TEXTAREA|SELECT/.test(a.tagName))||document.querySelector('details[open]'))return setTimeout(r,60000);location.reload()},60000)</script><?php endif ?></body></html>