<?php
require_once __DIR__.'/../core/functions.php';
require_once __DIR__.'/../core/csrf.php';
$admin=require_admin();
$msg='';

function luhn_valid(string $s): bool {
    if (!preg_match('/^[0-9]{8,32}$/',$s)) return false;
    $sum=0; $alt=false;
    for($i=strlen($s)-1;$i>=0;$i--) {
        $n=(int)$s[$i];
        if($alt){$n*=2;if($n>9)$n-=9;}
        $sum+=$n;$alt=!$alt;
    }
    return $sum%10===0;
}
function luhn_generate(int $length=16): string {
    $length=max(8,min(32,$length));
    $base='';
    for($i=0;$i<$length-1;$i++)$base.=(string)random_int(0,9);
    for($d=0;$d<=9;$d++)if(luhn_valid($base.$d))return $base.$d;
    throw new RuntimeException('Generation failed');
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf_check();
    if(isset($_POST['generate'])){
        $code=luhn_generate((int)($_POST['length']??16));
        $hash=password_hash($code,PASSWORD_DEFAULT);
        db()->prepare("INSERT INTO licenses(user_id,code_hash,label) VALUES(?,?,?)")
            ->execute([(int)$admin['id'],$hash,'Rexwe test license']);
        $msg='Üretilen test kodu: '.$code.' — bu kod yalnızca şimdi gösterilir.';
        log_event((int)$admin['id'],'license_generated');
    }
    if(isset($_POST['test'])){
        $code=preg_replace('/\D/','',(string)$_POST['code']);
        $msg=luhn_valid($code)?'Luhn kontrolü başarılı.':'Luhn kontrolü başarısız.';
    }
}
page_header('Luhn Lisans Araçları',$admin);
?>
<section class="panel"><h2>Lisans test kodu üret</h2>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
<label>Uzunluk</label><input type="number" name="length" min="8" max="32" value="16">
<button name="generate">Kod üret</button></form></section>
<section class="panel"><h2>Luhn testi</h2>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
<input name="code" placeholder="Test kodu" required>
<button name="test">Kontrol et</button></form>
<p><?=h($msg)?></p></section>
<?php page_footer(); ?>