<?php
class VeiserToranalyse extends IPSModuleStrict {
    private const SIGNALS=['FullCmd','PartCmd','Closed','Full','Part','Hold','Alarm','Manual'];
    public function Create(): void {
        parent::Create();
        foreach(self::SIGNALS as $k){$this->RegisterPropertyInteger($k,0);$this->RegisterPropertyBoolean($k.'Pol',true);}
         $this->RegisterPropertyInteger('AutoOutput',0);$this->RegisterPropertyBoolean('AutoOutputPol',true);$this->RegisterPropertyBoolean('OutputArbitrated',false);$this->RegisterPropertyBoolean('ArbitrationVerified16',false);$this->RegisterPropertyBoolean('UseRequestAction',false);
        foreach(['Merge'=>5,'Learn'=>28,'MaxOpen'=>90,'MinSave'=>3] as $k=>$v)$this->RegisterPropertyInteger($k,$v);
        for($i=0;$i<5;$i++)$this->RegisterPropertyBoolean('Day'.$i,true);
        $this->RegisterAttributeString('Store','{}');
        $this->RegisterAttributeString('Subscriptions','[]');
        if(!IPS_VariableProfileExists('VTA.Betriebsart')){IPS_CreateVariableProfile('VTA.Betriebsart',1);IPS_SetVariableProfileAssociation('VTA.Betriebsart',0,'Normalbetrieb','',-1);IPS_SetVariableProfileAssociation('VTA.Betriebsart',1,'Intelligente Automatik','',-1);}$this->RegisterVariableInteger('Mode','Betriebsart','VTA.Betriebsart',0);$this->EnableAction('Mode');
        foreach(['Today'=>'Öffnungen heute','Week'=>'Öffnungen diese Woche','Month'=>'Öffnungen diesen Monat','Year'=>'Öffnungen dieses Jahr','Requests'=>'Öffnungsanforderungen heute'] as $k=>$v)$this->RegisterVariableInteger($k,$v,'',10);
        $this->RegisterVariableBoolean('AutoRequest','Automatik-Anforderung','',30);
        $this->RegisterVariableString('Gate','Torstatus','',20);
        $this->RegisterTimer('Control',0,'VTA_Control($_IPS["TARGET"]);');
        $this->RegisterTimer('Daily',0,'VTA_Daily($_IPS["TARGET"]);');
        $this->SetVisualizationType(1);
    }
    private function read(): array {return json_decode($this->ReadAttributeString('Store'),true)?:[];}
    private function save(array $s): void {$this->WriteAttributeString('Store',json_encode($s,JSON_THROW_ON_ERROR));}
    private function locked(callable $f): void { $key='VTA'.$this->InstanceID;if(!IPS_SemaphoreEnter($key,5000))throw new Exception('Toranalyse belegt');try{$f();}finally{IPS_SemaphoreLeave($key);} }
    private function active(string $k): ?bool {$id=$this->ReadPropertyInteger($k);return $id>0&&IPS_VariableExists($id)&&IPS_GetVariable($id)['VariableType']===0 ? GetValueBoolean($id)===$this->ReadPropertyBoolean($k.'Pol'):null;}
    public function ApplyChanges(): void {
        parent::ApplyChanges();$this->SetVisualizationType(version_compare(IPS_GetKernelVersion(),'9.1','>=')?2:1);$this->RegisterMessage(0,IPS_KERNELSTARTED);
        if(IPS_GetKernelRunlevel()!==KR_READY)return;
        foreach(json_decode($this->ReadAttributeString('Subscriptions'),true)?:[] as $id)$this->UnregisterMessage($id,VM_UPDATE);
        $ids=[]; $invalid=[];
        foreach(self::SIGNALS as $k){$id=$this->ReadPropertyInteger($k);if($id===0&&$k!=='Closed')continue;if($this->active($k)===null){$invalid[]=$k;continue;}$ids[$id]=$id;}
        foreach($ids as $id)$this->RegisterMessage($id,VM_UPDATE);
        $this->WriteAttributeString('Subscriptions',json_encode(array_values($ids)));
        $this->SetStatus($this->active('Closed')!==null?102:104);
        if($this->active('Hold')===null)$this->SetValue('Mode',0);
        $this->locked(function()use($invalid){$s=$this->read();$s['start']??=time();$signature=[];foreach(self::SIGNALS as $k)$signature[$k]=[$this->ReadPropertyInteger($k),$this->ReadPropertyBoolean($k.'Pol')];$sig=hash('sha256',json_encode($signature));$closed=$this->active('Closed');if(($s['signature']??'')!==$sig){$s['signature']=$sig;$s['learningStart']=date('Y-m-d');$s['cycle']=null;$s['lastReq']=null;}if($closed!==false||($s['closed']??null)!==false)$s['cycle']=null;$s['closed']=$closed;$s['hold']=$this->active('Hold');foreach(self::SIGNALS as $k)$s['signals'][$k]=$this->active($k);$s['invalid']=$invalid;$s['days'][date('Y-m-d')]['partial']=true;$this->log($s,'Signale initialisiert: '.($closed===null?'Tor geschlossen fehlt':($closed?'Tor geschlossen aktiv':'Tor geschlossen inaktiv')).($invalid?' / ungültig: '.implode(', ',$invalid):''));$this->save($s);});
        $this->Daily();$this->Control();
    }
    private function log(array &$s,string $msg): void {$s['log'][]=[time(),$msg];$s['log']=array_slice($s['log'],-200);}
    public function MessageSink(int $TimeStamp,int $SenderID,int $Message,array $Data): void {
        if($Message===IPS_KERNELSTARTED){$this->ApplyChanges();return;}if($Message!==VM_UPDATE)return;
        $this->locked(function()use($TimeStamp,$SenderID,$Data){$s=$this->read();$t=time();$day=date('Y-m-d',$t);$slot=(int)date('G',$t)*4+intdiv((int)date('i',$t),15);$d=&$s['days'][$day];$d??=[];
            foreach(self::SIGNALS as $k){if($this->ReadPropertyInteger($k)!==$SenderID)continue;if($this->active($k)===null)continue;$raw=$Data[0]??GetValueBoolean($SenderID);$a=(bool)$raw===$this->ReadPropertyBoolean($k.'Pol');$previous=$s['signals'][$k]??null;$s['signals'][$k]=$a;if(!str_ends_with($k,'Cmd')&&$previous===$a&&$k!=='Closed')continue;$this->log($s,$k.' #'.$SenderID.' Rohwert '.((bool)$raw?'TRUE':'FALSE').' / '.($a?'aktiv':'inaktiv'));
                if(str_ends_with($k,'Cmd')&&$a){$last=$s['lastReq']??null;if(!$last||$t-$last['t']>$this->ReadPropertyInteger('Merge')){$d['req']=($d['req']??0)+1;$d['slots'][$slot]=($d['slots'][$slot]??0)+1;$s['lastReq']=['t'=>$t];$this->log($s,'Öffnungsanforderung '.$k);} }
                if(in_array($k,['Closed','Full','Part'],true)){
                    $closed=$k==='Closed'?$a:($s['signals']['Closed']??$this->active('Closed'));
                    if($closed===true){$s['cycle']=null;$s['closed']=true;}
                    elseif($closed===false){
                        if(empty($s['cycle'])&&(($s['closed']??null)===true||(($k==='Full'||$k==='Part')&&$a&&$previous===false))){
                            $s['cycle']=['day'=>$day,'type'=>'unknown'];$d['open']=($d['open']??0)+1;
                            if($this->active('Hold')!==true)$d['openSlots'][$slot]=($d['openSlots'][$slot]??0)+1;
                            $this->log($s,'Öffnung gezählt ('.$k.')');
                        }
                        $s['closed']=false;
                        if(!empty($s['cycle'])){
                            $new=($s['signals']['Full']??false)?'full':(($s['signals']['Part']??false)?'part':null);
                            if($new!==null){$c=&$s['cycle'];$old=$c['type'];if($old!==$new&&$old!=='full'){$cd=&$s['days'][$c['day']];if($old==='part')$cd['part']=max(0,($cd['part']??0)-1);$cd[$new]=($cd[$new]??0)+1;$c['type']=$new;$this->log($s,'Öffnung klassifiziert: '.$new);}unset($c,$cd);}
                        }
                    }
                }
                if($k==='Hold'){$d['holdSeen']=true;$s['hold']=$a;$this->log($s,$a?'Daueröffnung aktiv (Quelle unbekannt)':'Daueröffnung beendet');}
                if($k==='Alarm')$this->log($s,$a?'Alarm scharf':'Alarm unscharf');
            }$this->save($s);
        });$this->Control();$this->publish();
    }
    public function RequestAction(string $Ident,mixed $Value): void {if($Ident!=='Mode'||!in_array($Value,[0,1,'0','1'],true))throw new Exception('Ungültige Betriebsart');$Value=(int)$Value;if($Value===1&&!$this->controlReady())throw new Exception('Separate Automatik-Anforderung und Vorranglogik konfigurieren');$this->SetValue('Mode',$Value);$this->Control();$this->publish();}
    public function Daily(): void {$this->locked(function(){ $s=$this->read();$cut=((int)date('Y')-1).'-01-01';foreach($s['days']??[] as $d=>$v)if($d<$cut)unset($s['days'][$d]);$s['days'][date('Y-m-d')]['observed']=$this->GetStatus()===102;if($this->active('Hold')===true)$s['days'][date('Y-m-d')]['holdSeen']=true;$this->save($s);});$this->SetTimerInterval('Daily',max(1000,(strtotime('tomorrow')-time()+5)*1000));$this->Control();$this->publish();}
    private function outputID(): int { $id=$this->ReadPropertyInteger('AutoOutput'); return $id>0?$id:$this->GetIDForIdent('AutoRequest'); }
    private function controlReady(): bool {
        $id=$this->outputID();
        if(!$this->ReadPropertyBoolean('ArbitrationVerified16')||$id<=0||!IPS_VariableExists($id)||IPS_GetVariable($id)['VariableType']!==0||$this->active('Closed')===null||$this->active('Hold')===null||$this->active('Alarm')===null)return false;
        foreach(self::SIGNALS as $k)if($id===$this->ReadPropertyInteger($k))return false;
        return true;
    }
    public function Control(): void {
        $this->SetTimerInterval('Control',0);
        if(!$this->controlReady()){ $this->SetValue('AutoRequest',false); return; }
        $v=$this->view();$w=(int)date('N');$slot=(int)date('G')*4+intdiv((int)date('i'),15);$wanted=false;$next=strtotime('tomorrow');
        if($v['mode']===1&&$w<=5&&$this->active('Alarm')===false&&$this->active('Manual')!==true){
            foreach($v['profile'][$w-1]['windows'] as $win){
                if($slot>=$win['start']&&$slot<$win['end'])$wanted=true;
                foreach(['start','end'] as $edge){$at=strtotime('today')+$win[$edge]*900;if($at>time())$next=min($next,$at);}
            }
        }
        $id=$this->outputID();$internal=$id===$this->GetIDForIdent('AutoRequest');$raw=$internal?$wanted:($wanted===$this->ReadPropertyBoolean('AutoOutputPol'));if(!$internal)$this->SetValue('AutoRequest',false);
        try{if(GetValueBoolean($id)!==$raw){if(!$internal&&$this->ReadPropertyBoolean('UseRequestAction'))RequestAction($id,$raw);else SetValue($id,$raw);}}catch(Throwable $e){IPS_LogMessage('VTA', $e->getMessage());}
        $this->SetTimerInterval('Control',max(1000,($next-time())*1000));
    }
    private function view(): array {
        $s=$this->read();$days=$s['days']??[];$today=date('Y-m-d');$week=date('Y-m-d',strtotime('monday this week'));$month=date('Y-m-01');$year=date('Y-01-01');$tot=[];
        foreach(['Heute'=>$today,'Woche'=>$week,'Monat'=>$month,'Jahr'=>$year] as $label=>$from){$r=['open'=>0,'full'=>0,'part'=>0,'req'=>0];foreach($days as $d=>$v)if($d>=$from&&$d<=$today)foreach($r as $k=>$n)$r[$k]+=$v[$k]??0;$tot[$label]=$r;}
        $hist=[];for($i=6;$i>=0;$i--){$d=date('Y-m-d',strtotime('-'.$i.' days'));$hist[]=['day'=>substr($d,5),'open'=>$days[$d]['open']??0,'req'=>$days[$d]['req']??0];}
        $available=[];foreach(self::SIGNALS as $k)$available[$k]=$this->active($k)!==null;$commands=$available['FullCmd']||$available['PartCmd'];$profile=[];$age=max(0,(int)floor((time()-strtotime($s['learningStart']??date('Y-m-d',$s['start']??time())))/86400));
        for($w=1;$w<=7;$w++){$sum=array_fill(0,96,0);$n=0;for($i=1;$i<=min(90,$age);$i++){$ts=strtotime('-'.$i.' days');$d=date('Y-m-d',$ts);if($d<=($s['learningStart']??'')||(!$commands&&!empty($days[$d]['holdSeen']))||(int)date('N',$ts)!==$w||!empty($days[$d]['partial'])||empty($days[$d]['observed']))continue;$n++;foreach($days[$d][$commands?'slots':'openSlots']??[] as $k=>$v)$sum[$k]+=$v;}$windows=[];$max=max(1,intdiv($this->ReadPropertyInteger('MaxOpen'),15));if($w<=5&&$this->ReadPropertyBoolean('Day'.($w-1))&&$n>=3&&$age>=$this->ReadPropertyInteger('Learn')){for($j=0;$j<96;){$best=0;$len=0;$count=0;for($l=1;$l<=$max&&$j+$l<=96;$l++){$count+=$sum[$j+$l-1]/$n;$score=$count-1-0.25*$l;if($count-1>=$this->ReadPropertyInteger('MinSave')&&$score>$best){$best=$score;$len=$l;}}if($len){$windows[]=['start'=>$j,'end'=>$j+$len,'potential'=>round(array_sum(array_slice($sum,$j,$len))/$n-1,1)];$j+=$len;}else $j++;}}$profile[]=['samples'=>$n,'windows'=>$windows];}
        $closed=$this->active('Closed');$full=$this->active('Full');$part=$this->active('Part');$gate=$closed===true?'Geschlossen':($full===true?'Vollständig geöffnet':($part===true?'Fußgängerposition':'Zwischenposition / unbekannt'));if($closed===null||((int)$closed+(int)$full+(int)$part)>1)$gate='Signale prüfen';
        return ['tot'=>$tot,'hist'=>$hist,'profile'=>$profile,'age'=>$age,'learn'=>$this->ReadPropertyInteger('Learn'),'mode'=>$this->GetValue('Mode'),'controlReady'=>$this->controlReady(),'gate'=>$gate,'hold'=>$this->active('Hold'),'alarm'=>$this->active('Alarm'),'log'=>array_reverse($s['log']??[]),'max'=>$this->ReadPropertyInteger('MaxOpen'),'min'=>$this->ReadPropertyInteger('MinSave'),'available'=>$available,'commands'=>$commands,'ready'=>$this->active('Closed')!==null,'invalid'=>$s['invalid']??[],'signals'=>array_map(fn($k)=>['name'=>$k,'id'=>$this->ReadPropertyInteger($k),'active'=>$this->active($k)],self::SIGNALS)];
    }
    private function publish(): void {$v=$this->view();foreach(['Today'=>'Heute','Week'=>'Woche','Month'=>'Monat','Year'=>'Jahr'] as $k=>$p)$this->SetValue($k,$v['tot'][$p]['open']);$this->SetValue('Requests',$v['tot']['Heute']['req']);$this->SetValue('Gate',$v['gate']);try{$this->UpdateVisualizationValue(json_encode($v,JSON_THROW_ON_ERROR));}catch(Throwable $e){IPS_LogMessage('VTA',$e->getMessage());}}
    public function GetVisualizationTile(): string {return str_replace('/*INITIAL*/null',json_encode($this->view(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT),file_get_contents(__DIR__.'/module.html'));}
}
