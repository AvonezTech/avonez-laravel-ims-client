<?php

declare(strict_types=1);

use AvonezImsClient\AvonezImsClient\Data\Reports\Report;
use AvonezImsClient\AvonezImsClient\Data\Reports\ReportDefinition;
use AvonezImsClient\AvonezImsClient\Enums\PaymentReportView;
use AvonezImsClient\AvonezImsClient\Enums\ReportGrouping;
use AvonezImsClient\AvonezImsClient\Enums\ReportType;

it('reads what there is to report on, and how each may be narrowed', function (): void {
    fakeIms('reports');

    $available = ims()->reports()->available();

    expect($available)->toHaveCount(7)
        ->and($available->first())->toBeInstanceOf(ReportDefinition::class)
        ->and($available->pluck('report')->all())->toBe([
            'sales', 'purchases', 'profit-loss', 'inventory', 'payments', 'customers', 'suppliers',
        ])
        ->and($available->first()->title)->toBe('Sales')
        ->and($available->first()->options['group_by'])->toBe(['period', 'product', 'party'])
        ->and(sentRequest()->url())->toBe('https://ims.example.test/api/v1/reports');
});

it('reads the sales report, with its columns, rows and headline figures', function (): void {
    fakeIms('report-sales');

    $report = ims()->reports()->sales(
        from: '2026-12-01',
        until: '2026-12-09',
        groupBy: ReportGrouping::Product,
    );

    expect($report)->toBeInstanceOf(Report::class)
        ->and($report->report)->toBe('sales')
        ->and($report->title)->toBe('Sales')
        ->and($report->currency())->toBe('USD')
        ->and($report->headings())->toBe([
            'Product', 'Sales', 'Quantity', 'Amount (USD)', 'Charges (USD)',
            'Discount (USD)', 'Tax (USD)', 'Total (USD)', 'Returned (USD)', 'Net (USD)',
        ])
        ->and(sentRequest()->url())->toBe(
            'https://ims.example.test/api/v1/reports/sales'
            .'?from=2026-12-01&until=2026-12-09&group_by=product',
        );
});

it('reads a report row by column key', function (): void {
    fakeIms('report-sales');

    $row = ims()->reports()->sales()->records()->first();

    expect($row->get('label'))->toBe('Local Raksi')
        ->and($row->get('documents'))->toBe(2)
        ->and($row->get('quantity_label'))->toBe('27.00 ml')
        ->and($row->get('amount'))->toBe('4400.00')
        ->and($row->get('net'))->toBe('3650.00')
        ->and($row->get('no_such_column'))->toBeNull();
});

it('reads a headline figure by its label', function (): void {
    fakeIms('report-sales');

    $report = ims()->reports()->sales();

    expect($report->stat('Amount')?->value)->toBe('$4,400.00')
        ->and($report->stat('Amount')?->description)->toBe('$0.00 charges, $800.00 discount')
        ->and($report->stat('Amount')?->isKnown())->toBeTrue()
        ->and($report->stat('Margin'))->toBeNull();
});

it('reads the chart a report drew over time', function (): void {
    fakeIms('report-sales');

    $chart = ims()->reports()->sales()->chart;

    expect($chart?->type)->toBe('line')
        ->and($chart?->heading)->toBe('Sales over time')
        ->and($chart?->labels)->toHaveCount(9)
        ->and($chart?->datasets)->toHaveCount(2);
});

it('groups the sales report by period where nothing was asked for', function (): void {
    fakeIms('report-sales');

    ims()->reports()->sales();

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/reports/sales?group_by=period');
});

it('narrows the sales report to one product', function (): void {
    fakeIms('report-sales');

    ims()->reports()->sales(productId: 12, productVariantId: 44, currency: 'NPR');

    expect(sentRequest()->url())->toContain('currency=NPR')
        ->and(sentRequest()->url())->toContain('product_id=12')
        ->and(sentRequest()->url())->toContain('product_variant_id=44');
});

it('reads the purchases report', function (): void {
    fakeIms('report-sales');

    ims()->reports()->purchases(groupBy: ReportGrouping::Party);

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/reports/purchases?group_by=party');
});

it('reads the profit and loss, line by line', function (): void {
    fakeIms('report-profit-loss');

    $report = ims()->reports()->profitLoss(from: '2026-12-01', until: '2026-12-09');

    expect($report->report)->toBe('profit-loss')
        ->and($report->headings())->toBe(['Line', 'Amount (USD)', 'Note'])
        ->and($report->records())->toHaveCount(11)
        ->and($report->records()->first()->get('line'))->toBe('Sales before discount')
        ->and($report->records()->firstWhere('id', 'gross_profit')?->get('amount'))->toBe('3519.80')
        ->and($report->records()->firstWhere('id', 'gross_profit')?->get('note'))->toBe('96.4%')
        ->and($report->stat('Net profit')?->value)->toBe('$3,519.80')
        ->and(sentRequest()->url())->toContain('separate_discounts=1');
});

it('folds discounts into revenue when told to', function (): void {
    fakeIms('report-profit-loss');

    ims()->reports()->profitLoss(separateDiscounts: false);

    expect(sentRequest()->url())->toContain('separate_discounts=0');
});

it('reads the payments report by how money was taken', function (): void {
    fakeIms('report-sales');

    ims()->reports()->payments();

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/reports/payments?view=method');
});

it('reads the payments report by how overdue money is', function (): void {
    fakeIms('report-sales');

    ims()->reports()->payments(view: PaymentReportView::Ageing);

    expect(sentRequest()->url())->toContain('view=ageing');
});

it('reads the inventory report, narrowed to a supplier', function (): void {
    fakeIms('report-sales');

    ims()->reports()->inventory(supplierId: 7);

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/reports/inventory?supplier_id=7');
});

it('reads the customer and supplier reports', function (string $method, string $path): void {
    fakeIms('report-sales');

    ims()->reports()->{$method}(from: '2026-12-01');

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/reports/'.$path.'?from=2026-12-01');
})->with([
    ['customers', 'customers'],
    ['suppliers', 'suppliers'],
]);

it('reads any report by name, for a report added after this package shipped', function (): void {
    fakeIms('report-sales');

    ims()->reports()->read('wastage', ['from' => '2026-12-01']);

    expect(sentRequest()->url())
        ->toBe('https://ims.example.test/api/v1/reports/wastage?from=2026-12-01');
});

it('reads a report by its type', function (): void {
    fakeIms('report-sales');

    ims()->reports()->read(ReportType::ProfitLoss);

    expect(sentRequest()->url())->toBe('https://ims.example.test/api/v1/reports/profit-loss');
});

it('reports in one branch when asked to', function (): void {
    fakeIms('report-sales');

    ims()->reports()->forBranch(2)->sales();

    expect(sentRequest()->header('X-Branch'))->toBe(['2']);
});

it('reads a report over a fiscal year instead of between two dates', function (): void {
    fakeIms('report-sales');

    ims()->reports()->profitLoss(fiscalYear: 2);

    // One parameter per year, because IMS reads `fiscal_year` as a list and
    // would drop a comma-joined string — answering about this month instead.
    expect(sentRequest()->url())
        ->toContain('fiscal_year%5B0%5D=2')
        ->and(sentRequest()->url())->not->toContain('from=');
});

it('reads several years as one span', function (): void {
    fakeIms('report-sales');

    ims()->reports()->sales(fiscalYear: [1, 2]);

    expect(sentRequest()->url())
        ->toContain('fiscal_year%5B0%5D=1')
        ->and(sentRequest()->url())->toContain('fiscal_year%5B1%5D=2');
});

it('says which years a report was actually read over', function (): void {
    fakeIms('report-sales');

    expect(ims()->reports()->sales()->fiscalYearIds())->toBe([]);
});

it('cuts the trade by category, which IMS now groups by', function (): void {
    fakeIms('report-sales');

    ims()->reports()->sales(groupBy: ReportGrouping::Category);

    expect(sentRequest()->url())->toContain('group_by=category');
});
