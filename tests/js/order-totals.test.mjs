import test from 'node:test';
import assert from 'node:assert/strict';
import {toCents,orderTotals} from '../../resources/js/order-totals.js';

test('multiple card types, discount, shipping and deposit use integer piastres',()=>{
    assert.deepEqual(orderTotals([{quantity:100,unit_price:'7.50'},{quantity:50,unit_price:'2.25'}],'12.50','70','200'),{subtotal:86250,discount:1250,shipping:7000,paid:20000,total:92000,balance:72000,valid:true});
    assert.equal(toCents('0.1'),10);
});
test('invalid entries and overpayments are visible before saving',()=>{
    for(const value of ['-1','1.234','abc','']) assert.equal(toCents(value),null);
    assert.equal(orderTotals([{quantity:1,unit_price:'5'}],'0','0','6').valid,false);
    assert.equal(orderTotals([{quantity:1,unit_price:'5'}],'6','0','0').valid,false);
    assert.equal(orderTotals([{quantity:1.5,unit_price:'5'}],'0','0','0'),null);
});
