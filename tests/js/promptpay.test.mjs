import test from 'node:test';
import assert from 'node:assert/strict';
import QRCode from 'qrcode';
import generatePayload from 'promptpay-qr';
import jsQR from 'jsqr';
import { PNG } from 'pngjs';
function parse(payload) { const fields={}; for(let i=0;i<payload.length;){const tag=payload.slice(i,i+2),length=Number(payload.slice(i+2,i+4));assert.ok(Number.isInteger(length)&&length>=0);fields[tag]=payload.slice(i+4,i+4+length);i+=4+length;}return fields; }
function crc16(text){let crc=0xffff;for(const c of text){crc^=c.charCodeAt(0)<<8;for(let bit=0;bit<8;bit++)crc=((crc&0x8000)?(crc<<1)^0x1021:crc<<1)&0xffff;}return crc.toString(16).toUpperCase().padStart(4,'0');}
for(const [type,id,proxy] of [['phone','0812345678','0066812345678'],['tax-id','1234567890123','1234567890123']]) {
 test(`PromptPay ${type}: QR decodes to the correct recipient, price and valid CRC`,async()=>{
  const payload=generatePayload(id,{amount:399.5});const fields=parse(payload);const merchant=parse(fields['29']);
  assert.equal(fields['53'],'764');assert.equal(fields['54'],'399.50');assert.equal(fields['58'],'TH');assert.equal(merchant['00'],'A000000677010111');assert.equal(merchant[type==='phone'?'01':'02'],proxy);assert.equal(fields['63'],crc16(payload.slice(0,-4)));
  const png=PNG.sync.read(await QRCode.toBuffer(payload,{width:320,margin:4,errorCorrectionLevel:'M'}));
  const decoded=jsQR(new Uint8ClampedArray(png.data),png.width,png.height);assert.equal(decoded?.data,payload);
 });
}
