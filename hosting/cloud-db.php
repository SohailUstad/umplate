<?php
// Hosting adapter: keep application PHP unchanged while using the managed D1 binding.
class CloudStatement {
 private $stmt;
 public function __construct(private CloudDatabase $db,private string $sql) {$this->stmt=$db->pdo->prepare($sql);}
 public function execute(?array $values=null): bool {
  if($this->db->transaction&&!preg_match('/^\s*(SELECT|PRAGMA)/i',$this->sql)){
   foreach(($values??[]) as $k=>$v)$this->stmt->bindValue(is_int($k)?$k+1:$k,$v,is_int($v)?PDO::PARAM_INT:($v===null?PDO::PARAM_NULL:PDO::PARAM_STR));
   $this->db->pending[]=$this->stmt;return true;
  }
  return $this->stmt->execute($values??[]);
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT): mixed{return $this->stmt->fetch($mode);}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT): array{return $this->stmt->fetchAll($mode);}
 public function fetchColumn(int $column=0): mixed{return $this->stmt->fetchColumn($column);}
}
class CloudDatabase {
 public PDO $pdo;public bool $transaction=false;public array $pending=[];
 public function __construct(){$this->pdo=new PDO('cfd1:mainDb',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
 public function prepare(string $sql): CloudStatement{return new CloudStatement($this,$sql);}
 public function query(string $sql): CloudStatement{$s=$this->prepare($sql);$s->execute();return $s;}
 public function exec(string $sql): mixed {return $this->pdo->exec($sql);}
 public function setAttribute($key,$value): bool{return true;}
 public function quote(string $value): string{return $this->pdo->quote($value);}
 public function lastInsertId(): string|false{return $this->pdo->lastInsertId();}
 public function beginTransaction(): bool{$this->transaction=true;$this->pending=[];return true;}
 public function inTransaction(): bool{return $this->transaction;}
 public function commit(): bool{if($this->pending)$this->pdo->cfd1Batch($this->pending);$this->pending=[];$this->transaction=false;return true;}
 public function rollBack(): bool{$this->pending=[];$this->transaction=false;return true;}
}
function cloud_response(mixed $data,int $code=200,?string $binary=null,?string $mime=null,?string $filename=null): never {
 echo json_encode(['status'=>$code,'data'=>$data,'session'=>$_SESSION,'binary'=>$binary,'mime'=>$mime,'filename'=>$filename],JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
