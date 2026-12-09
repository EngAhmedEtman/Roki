import test from 'node:test';
import assert from 'node:assert/strict';
import {parseCents,transferPreview,settlementPreview,custodyPreview} from '../../resources/js/finance-math.js';
test('Arabic and Persian input preserves exact cents',()=>{assert.equal(parseCents('١٠٠٧٫٥٠'),100750);assert.equal(parseCents('۱۲.۵'),1250);assert.equal(parseCents('1.234'),null);assert.equal(parseCents('-1'),null);});
test('transfer preview includes fees and courier preview distinguishes surplus',()=>{assert.deepEqual(transferPreview(200000,0,100000,750),{from:99250,to:100000});assert.deepEqual(settlementPreview(265000,262000),{fee:3000,surplus:0,warning:false});assert.equal(settlementPreview(10000,12000).surplus,2000);assert.equal(settlementPreview(10000,1000).warning,true);});

test('custody grants and returns conserve money while expenses reduce only custody', () => {
    const grant = custodyPreview(100000, 0, parseCents('٣٠٠٫٢٥'), 'grant');
    assert.deepEqual(grant, {cash: 69975, custody: 30025});
    const expense = custodyPreview(grant.cash, grant.custody, 12525, 'expense');
    assert.deepEqual(expense, {cash: 69975, custody: 17500});
    const returned = custodyPreview(expense.cash, expense.custody, 17500, 'return');
    assert.deepEqual(returned, {cash: 87475, custody: 0});
    assert.equal(returned.cash, 100000 - 12525);
});
