<?php

namespace App\Services;

use App\Models\{AiSetting, Product, ShopSetting};
use Illuminate\Support\Facades\{Cache, DB, File, Storage};

class KnowledgeService
{
    public function rebuild(): array
    {
        return Cache::lock('knowledge-rebuild', 180)->block(1, function () {
            $rows = [];
            $documents = 0;
            $catalog = app(SkillCatalog::class)->skills()->keyBy('id');
            foreach ([Storage::disk('local')->path('skills'), Storage::disk('local')->path('knowledge'), public_path('knowledge')] as $directory) {
                if (!is_dir($directory)) continue;
                foreach (File::allFiles($directory) as $file) {
                    if (strtolower($file->getExtension()) !== 'md' || $file->isLink() || !str_starts_with($file->getRealPath(), realpath($directory).DIRECTORY_SEPARATOR)) continue;
                    $id = $file->getBasename('.md');
                    $skill = $catalog->get($id);
                    $text = $file->getContents();
                    preg_match('/^#\s+(.+)$/mu', $text, $heading);
                    $title = $skill['display_title'] ?? $skill['title'] ?? ($heading[1] ?? $id);
                    $prefix = $skill ? implode(' ', [$skill['description'], $skill['category_label'], ...$skill['trigger']]) : '';
                    $this->chunks($rows, basename($directory).'/'.$file->getRelativePathname(), $title, $skill ? '/skill/'.$id : '/#skills', $prefix."\n".$text);
                    $documents++;
                }
            }
            // Index the actual public landing page, never authenticated CRM/account views.
            $view = app(\App\Http\Controllers\SkillController::class)->index(\Illuminate\Http\Request::create('/'), app(SkillCatalog::class))->render();
            preg_match('~<main\b[^>]*>(.*?)</main>~si', $view, $main);
            $html = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~si', '', $main[1] ?? '');
            $text = html_entity_decode(strip_tags(preg_replace('~<[^>]+>~', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->chunks($rows, 'website/home', 'ข้อมูลบนเว็บไซต์ Wizard Skill', '/', preg_replace('/\s+/u', ' ', $text));
            $documents++;
            DB::transaction(function () use ($rows) {
                DB::table('knowledge_chunks')->delete();
                foreach (array_chunk($rows, 100) as $batch) DB::table('knowledge_chunks')->insert($batch);
                AiSetting::current()->update(['indexed_at'=>now()]);
            });
            return ['documents'=>$documents, 'chunks'=>count($rows)];
        });
    }

    private function chunks(array &$rows, string $source, string $title, string $path, string $text): void
    {
        $text = str_replace("\r\n", "\n", $text);
        for ($offset = 0; $offset < mb_strlen($text); $offset += 1200) {
            $content = trim(mb_substr($text, $offset, 1450));
            if ($content === '') continue;
            $rows[] = ['source'=>mb_substr($source, 0, 255), 'title'=>mb_substr($title, 0, 255), 'link_path'=>$path, 'content'=>$content, 'created_at'=>now(), 'updated_at'=>now()];
        }
    }

    public function search(string $query): array
    {
        $query = mb_strtolower($query);
        preg_match_all('/[a-z0-9]{2,}|[ก-๙]+/u', $query, $matches);
        $terms = [];
        foreach ($matches[0] as $word) {
            $terms[] = $word;
            if (preg_match('/[ก-๙]/u', $word) && mb_strlen($word) > 4) {
                for ($i=0; $i<mb_strlen($word)-3; $i+=2) $terms[] = mb_substr($word, $i, 4);
            }
        }
        $terms = array_slice(array_values(array_unique($terms)), 0, 28);
        if (!$terms) return [];
        $score = [];
        $bindings = [];
        foreach ($terms as $term) {
            $score[] = '(CASE WHEN LOWER(title) LIKE ? THEN 8 ELSE 0 END + CASE WHEN LOWER(content) LIKE ? THEN 1 ELSE 0 END)';
            $bindings[] = '%'.$term.'%';
            $bindings[] = '%'.$term.'%';
        }
        return DB::table('knowledge_chunks')->select('source','title','link_path','content')
            ->selectRaw(implode(' + ', $score).' AS relevance', $bindings)
            ->where(function ($q) use ($terms) { foreach ($terms as $term) $q->orWhereRaw('LOWER(title) LIKE ? OR LOWER(content) LIKE ?', ['%'.$term.'%', '%'.$term.'%']); })
            ->orderByDesc('relevance')->orderBy('id')->limit(8)->get()->map(fn ($row)=>(array)$row)->all();
    }

    public function products(): array
    {
        return Product::where('active', true)->orderByDesc('is_default')->orderBy('id')->get()->map(fn ($p)=>[
            'id'=>$p->id, 'name'=>$p->name, 'description'=>$p->description,
            'price_thb'=>number_format($p->sale_price_satang / 100, 2, '.', ''),
            'regular_price_thb'=>number_format($p->price_satang / 100, 2, '.', ''),
            'token_days'=>$p->token_days, 'token_max_uses'=>$p->token_max_uses,
            'cart_url'=>route('shop.cart', ['product'=>$p->id]),
        ])->all();
    }

    public function currentFacts(): string
    {
        return json_encode([
            'products'=>$this->products(), 'shop_ready'=>ShopSetting::current()->ready(),
            'purchase_flow'=>'เลือกสินค้า → สมัคร/เข้าสู่ระบบ → สั่งซื้อ → สแกน QR หรือโอนตามช่องทาง → แนบสลิป → ตรวจสอบ → รับ Token ในบัญชี / อีเมลเมื่อร้านเปิดส่งเมล',
            'downloads'=>'ต้องเข้าสู่ระบบและใส่ Token ที่ยังใช้ได้ก่อนดาวน์โหลดไฟล์',
            'support_url'=>route('contact'), 'shop_url'=>route('shop.catalog'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
