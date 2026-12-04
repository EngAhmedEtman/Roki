import test from 'node:test';
import assert from 'node:assert/strict';
import {parseCents,transferPreview,settlementPreview} from '../../resources/js/finance-math.js';
test('Arabic and Persian input preserves exact cents',()=>{assert.equal(parseCents('١٠٠٧٫٥٠'),100750);assert.equal(parseCents('۱۲.۵'),1250);assert.equal(parseCents('1.234'),null);assert.equal(parseCents('-1'),null);});
test('transfer preview includes fees and courier preview distinguishes surplus',()=>{assert.deepEqual(transferPreview(200000,0,100000,750),{from:99250,to:100000});assert.deepEqual(settlementPreview(265000,262000),{fee:3000,surplus:0,warning:false});assert.equal(settlementPreview(10000,12000).surplus,2000);assert.equal(settlementPreview(10000,1000).warning,true);});
