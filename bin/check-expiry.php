<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Inti/KoneksiBasisData.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit("Not found\n");}
$db=KoneksiBasisData::connection();
$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$nextSevenDays=(new DateTimeImmutable($today,new DateTimeZone('Asia/Jakarta')))->modify('+7 days')->format('Y-m-d');
$db->beginTransaction();
try{
 $db->exec("DELETE FROM percobaan_masuk WHERE dibuat_pada < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)");
 $q=$db->prepare("UPDATE langganan SET status='berakhir' WHERE berakhir_pada < ? AND status IN ('aktif','akan_berakhir')");
 $q->execute([$today]);
 $q=$db->prepare("UPDATE langganan SET status='akan_berakhir' WHERE berakhir_pada BETWEEN ? AND ? AND status='aktif'");
 $q->execute([$today,$nextSevenDays]);
 $q=$db->prepare("SELECT l.id,l.berakhir_pada,p.nama produk,c.nama pelanggan FROM langganan l JOIN detail_transaksi d ON d.id=l.detail_transaksi_id JOIN produk p ON p.id=d.produk_id LEFT JOIN transaksi t ON t.id=d.transaksi_id LEFT JOIN pelanggan c ON c.id=t.pelanggan_id WHERE l.status='akan_berakhir' AND l.berakhir_pada IS NOT NULL AND NOT EXISTS(SELECT 1 FROM notifikasi n WHERE n.jenis='masa_aktif' AND n.tautan=CONCAT('/langganan/',l.id) AND DATE(DATE_ADD(n.dibuat_pada, INTERVAL 7 HOUR))=?)");
 $q->execute([$today]);
 $ins=$db->prepare("INSERT INTO notifikasi(jenis,judul,pesan,tautan) VALUES('masa_aktif',?,?,?)");
 foreach($q->fetchAll() as $r) {
  $ins->execute(['Subscription expiring soon', $r['produk'].' for '.($r['pelanggan']?:'walk-in customer'). ' expires on '.$r['berakhir_pada'].'.', '/langganan/'.$r['id']]);
 }
 $db->commit();
 echo "Subscription expiry check completed.\n";
}catch(Throwable $e){
 $db->rollBack();fwrite(STDERR,$e->getMessage()."\n");exit(1);
}
