<?php

namespace App\Http\Controllers;

use App\Services\SalesChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SalesChatController extends Controller
{
    public function store(Request $request, SalesChatService $chat)
    {
        $data = $request->validate(['message'=>'required|string|max:1200']);
        $lock = Cache::lock('sales-chat-'.hash('sha256', $request->session()->getId()), 60);
        if (!$lock->get()) return response()->json(['message'=>'กรุณารอคำตอบก่อนส่งข้อความถัดไป'], 429);
        try {
            $history = $request->session()->get('sales_chat_history', []);
            $result = $chat->reply(trim($data['message']), $history);
            if ($result['available']) {
                $history[] = ['role'=>'user', 'content'=>$data['message']];
                $history[] = ['role'=>'assistant', 'content'=>$result['answer']];
                $request->session()->put('sales_chat_history', array_slice($history, -6));
            }
            return response()->json($result)->header('Cache-Control','private, no-store');
        } finally { $lock->release(); }
    }

    public function reset(Request $request)
    {
        $request->session()->forget('sales_chat_history');
        return response()->json(['ok'=>true]);
    }
}
