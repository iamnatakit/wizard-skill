<?php
namespace App\Services\Knowledge;
class MockEmbedding
{
    public function terms(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}\p{M}]+/u',mb_strtolower($text),$matches);
        $tokens=[];
        foreach($matches[0] as $word) {
            $tokens[]=$word;
            // Thai has no mandatory whitespace between words; deterministic character n-grams.
            if(preg_match('/\p{Thai}/u',$word)) for($i=0;$i<mb_strlen($word)-1;$i++) $tokens[]=mb_substr($word,$i,2);
        }
        return array_values(array_unique(array_slice($tokens,0,1800)));
    }
    public function vector(string $text): array
    {
        $v=array_fill(0,64,0.0);
        foreach($this->terms($text) as $term) {
            $h=hash('sha256',$term);
            $v[hexdec(substr($h,0,4))%64]+=hexdec(substr($h,4,2))%2?1:-1;
        }
        $n=sqrt(array_sum(array_map(fn($x)=>$x*$x,$v)));
        return $n?array_map(fn($x)=>round($x/$n,6),$v):$v;
    }
    public function chunks(string $text): array
    {
        $chunks=[];
        for($i=0;$i<mb_strlen($text);$i+=750) {
            $piece=mb_substr($text,$i,900);
            $chunks[]=$piece;
            if($i+900>=mb_strlen($text))break;
        }
        return $chunks;
    }
}
