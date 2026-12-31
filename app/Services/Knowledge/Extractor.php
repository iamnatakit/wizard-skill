<?php
namespace App\Services\Knowledge;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use ZipArchive;
use DOMDocument;
use DOMXPath;

class Extractor
{
    private function reject(string $reason): never {throw ValidationException::withMessages(['document'=>$reason]);}
    public function extract(UploadedFile $file): array
    {
        $path=$file->getRealPath();
        $format=strtolower($file->getClientOriginalExtension());
        if(!$path||!$file->isValid()||$file->getSize()>2097152||!in_array($format,['pdf','docx','txt','md'],true)) $this->reject('Unsupported document or exceeds 2 MiB.');
        $signature=file_get_contents($path,false,null,0,8);
        if($format==='pdf') {
            if(!str_starts_with($signature,'%PDF-')) $this->reject('Invalid PDF.');
            $text=$this->pdf($path);
        } elseif($format==='docx') {
            if(!str_starts_with($signature,"PK\x03\x04")) $this->reject('Invalid DOCX.');
            $text=$this->docx($path);
        } else {
            $text=file_get_contents($path);
        }
        if(!is_string($text)||!mb_check_encoding($text,'UTF-8')||str_contains($text,"\0")) $this->reject('Document requires readable UTF-8 text.');
        $text=trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',' ',str_replace(["\r\n","\r"],"\n",$text)));
        if(mb_strlen($text)<1||mb_strlen($text)>18000) $this->reject('No extractable text or exceeds 18,000 characters.');
        $name=mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','',basename(str_replace('\\','/',$file->getClientOriginalName())))?:'document',0,180);
        return ['text'=>$text,'name'=>$name,'format'=>$format,'sha256'=>hash_file('sha256',$path)];
    }
    private function docx(string $path): string
    {
        if(!class_exists(ZipArchive::class)) $this->reject('DOCX capability unavailable.');
        $zip=new ZipArchive();
        if($zip->open($path,ZipArchive::RDONLY)!==true) $this->reject('Invalid DOCX archive.');
        try {
            $entry=$zip->statName('word/document.xml');
            if(!$entry||$entry['size']>200000||$entry['size']<1||$zip->numFiles>200) $this->reject('DOCX document XML missing or oversized.');
            $xml=$zip->getFromName('word/document.xml',200001);
            if(!$xml||strlen($xml)>200000||!mb_check_encoding($xml,'UTF-8')||str_contains($xml,"\0")||preg_match('/<!\s*(DOCTYPE|ENTITY)/i',$xml)) $this->reject('Unsafe DOCX XML.');
            $dom=new DOMDocument();
            if(!@$dom->loadXML($xml,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) $this->reject('Invalid DOCX XML.');
            $xp=new DOMXPath($dom);$xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $paragraphs=[];
            foreach($xp->query('//w:p') as $p) {
                $parts=[];
                foreach($xp->query('.//w:t',$p) as $t) $parts[]=$t->textContent;
                $paragraphs[]=implode('',$parts);
            }
            return implode("\n",$paragraphs);
        } finally {$zip->close();}
    }
    private function pdf(string $path): string
    {
        // No shell, no network, fixed executable and first 20 pages only. Fail closed on shared host.
        if(!config('knowledge.pdf_enabled')||!is_executable('/usr/bin/pdftotext')||!function_exists('proc_open')) $this->reject('PDF extraction disabled/unavailable on this host. Use TXT or DOCX.');
        $process=new Process(['/usr/bin/pdftotext','-f','1','-l','20','-enc','UTF-8','-nopgbrk',$path,'-']);
        $process->setTimeout(8);$bytes=0;
        try {
            $process->run(function($type,$buffer) use(&$bytes) {
                $bytes+=strlen($buffer);
                if($bytes>200000) throw new \RuntimeException('Output limit.');
            });
            if(!$process->isSuccessful()) throw new \RuntimeException('PDF extraction failed.');
            return $process->getOutput();
        } catch(\Throwable) {$this->reject('PDF extraction failed or exceeded processing limits.');}
        finally {if($process->isRunning())$process->stop(0);}
    }
}
