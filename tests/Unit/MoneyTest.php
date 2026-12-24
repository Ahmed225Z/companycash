<?php

use App\Support\Money;

test('values arrive in canonical form whatever their shape', function () {
    expect(Money::of(null))->toBe('0.00')
        ->and(Money::of(0))->toBe('0.00')
        ->and(Money::of(1250))->toBe('1250.00')
        ->and(Money::of('1250.5'))->toBe('1250.50')
        ->and(Money::of('1250.50'))->toBe('1250.50')
        ->and(Money::of(-80.5))->toBe('-80.50');
});

test('a float that is a hair under rounds up, not down', function () {
    // What SQLite hands back from SUM(1.00 + 2.00) can be 2.9999999999999996.
    expect(Money::of(2.9999999999999996))->toBe('3.00')
        ->and(Money::of(0.30000000000000004))->toBe('0.30');
});

test('addition stays exact where floats would not', function () {
    expect(Money::add('0.10', '0.20'))->toBe('0.30')
        ->and(Money::add('0.1', '0.2'))->toBe('0.30')
        ->and(Money::sum(['0.07', '0.07', '0.07']))->toBe('0.21')
        ->and(Money::sum([]))->toBe('0.00');
});

test('a long run of cents does not drift', function () {
    $amounts = array_fill(0, 1000, '0.07');

    expect(Money::sum($amounts))->toBe('70.00');
});

test('subtraction and comparison work to the cent', function () {
    expect(Money::subtract('1000.00', '249.99'))->toBe('750.01')
        ->and(Money::compare('10.00', '10.001'))->toBe(0)
        ->and(Money::compare('10.01', '10.00'))->toBe(1)
        ->and(Money::compare('9.99', '10.00'))->toBe(-1)
        ->and(Money::greaterThan('12500.00', '10000.00'))->toBeTrue()
        ->and(Money::max('12500.00', '10000.00'))->toBe('12500.00');
});

test('zero and sign are reported honestly', function () {
    expect(Money::isZero('0'))->toBeTrue()
        ->and(Money::isZero('0.004'))->toBeTrue()
        ->and(Money::isZero('0.01'))->toBeFalse()
        ->and(Money::isPositive('0.01'))->toBeTrue()
        ->and(Money::isPositive('-0.01'))->toBeFalse();
});

test('dividing by nothing gives nothing rather than an error', function () {
    expect(Money::divide('1000.00', 4))->toBe('250.00')
        ->and(Money::divide('1000.00', 0))->toBe('0.00')
        ->and(Money::multiply('1250.50', 2))->toBe('2501.00');
});

test('a share of a limit reads as a percentage', function () {
    expect(Money::percentOf('12500.00', '10000.00'))->toBe(125.0)
        ->and(Money::percentOf('8000.00', '10000.00'))->toBe(80.0)
        ->and(Money::percentOf('3333.33', '10000.00'))->toBe(33.33)
        ->and(Money::percentOf('500.00', '0'))->toBe(0.0);
});

test('a figure goes to the nearest pound, half a pound up (D-083)', function () {
    expect(Money::toPound('4696.80'))->toBe('4697.00')
        ->and(Money::toPound('2512.50'))->toBe('2513.00')
        ->and(Money::toPound('2512.49'))->toBe('2512.00')
        ->and(Money::toPound('587.10'))->toBe('587.00')
        ->and(Money::toPound('4738'))->toBe('4738.00')
        ->and(Money::toPound('-2.50'))->toBe('-3.00')
        ->and(Money::toPound(null))->toBe('0.00');
});
