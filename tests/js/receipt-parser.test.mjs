import {test} from 'node:test';
import assert from 'node:assert/strict';
import {parseReceipt} from '../../resources/js/receipts/parse-receipt.js';
test('extracts a full spaced GCash reference and amount',()=>{
 assert.deepEqual(parseReceipt('Payment successful\nAmount paid PHP 550.00\nReference No. 1234 5678 90123'),{reference:'1234567890123',amount:'550.00'});
});
test('supports a reference on the next line and bank letters/separators',()=>{
 assert.deepEqual(parseReceipt('Transaction ID\nABC-2026-123456\nTotal amount\nPHP 1,250.50'),{reference:'ABC-2026-123456',amount:'1250.50'});
});
test('does not invent a reference from unlabelled phone or account numbers',()=>{
 assert.deepEqual(parseReceipt('Sent to Juan\n09171234567\nPHP 100.00'),{reference:null,amount:'100.00'});
});
test('does not treat an amount line as a missing reference',()=>{
 assert.deepEqual(parseReceipt('Reference No.\nAmount PHP 550.00'),{reference:null,amount:'550.00'});
});
test('does not guess between several unlabelled currency amounts',()=>{
 assert.deepEqual(parseReceipt('PHP 1000.00\nPHP 5000.00'),{reference:null,amount:null});
});
test('prefers labelled paid amount over fees and balances',()=>{
 assert.deepEqual(parseReceipt('Balance PHP 5000.00\nAmount sent: PHP 550.00\nFee PHP 10.00\nRef # AB123456789'),{reference:'AB123456789',amount:'550.00'});
});
test('rejects truncated decimal amounts and empty input',()=>{
 assert.deepEqual(parseReceipt('Amount 12.345'),{reference:null,amount:null});
 assert.deepEqual(parseReceipt(''),{reference:null,amount:null});
});
