<?php

use App\Support\IndianCurrency;

it('spells whole rupees for a credit note amount', function (): void {
    expect(IndianCurrency::inWords(3540))
        ->toBe('Rupees Three Thousand Five Hundred Forty Only');
});

it('spells paise without changing the rupee amount', function (): void {
    expect(IndianCurrency::inWords(118.18))
        ->toBe('Rupees One Hundred Eighteen and Eighteen Paise Only')
        ->and(IndianCurrency::inWords(100.5))
        ->toBe('Rupees One Hundred and Fifty Paise Only')
        ->and(IndianCurrency::inWords(0))
        ->toBe('Rupees Zero Only');
});

it('spells lakh and crore groups', function (): void {
    expect(IndianCurrency::inWords(123456))
        ->toBe('Rupees One Lakh Twenty Three Thousand Four Hundred Fifty Six Only')
        ->and(IndianCurrency::inWords(10000000))
        ->toBe('Rupees One Crore Only');
});
