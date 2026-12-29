<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
class OrderTokenMail extends Mailable {
 public function __construct(public string $orderNumber,public string $productName,public string $tokenCode,public string $accountUrl,public string $senderAddress,public string $senderName){}
 public function build(){return $this->from($this->senderAddress,$this->senderName)->subject('Wizard Skill — ชำระเงินสำเร็จและ Token ของคุณ')->view('emails.order-token');}
}
