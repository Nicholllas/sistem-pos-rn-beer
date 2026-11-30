<?php

namespace App\Models;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockBatch extends Model
{
    protected $fillable = [
        'product_id',
        'source_type',
        'source_id',
        'qty_in',
        'qty_remaining',
        'qty_taken_from_box',
        'box_opened_at',
        'box_emptied_at',
        'box_updated_by',
        'cost_price',
        'batch_date',
        'created_by',
    ];

    protected $casts = [
        'qty_in' => 'integer',
        'qty_remaining' => 'integer',
        'qty_taken_from_box' => 'integer',
        'box_opened_at' => 'datetime',
        'box_emptied_at' => 'datetime',
        'cost_price' => 'decimal:2',
        'batch_date' => 'date',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function saleItemBatches(): HasMany
    {
        return $this->hasMany(SaleItemBatch::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function boxUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'box_updated_by');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(StockBatchTransfer::class)->latest('id');
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class, 'source_id');
    }

    public function sourcePurchase(): ?Purchase
    {
        if ($this->source_type !== 'purchase' || ! $this->source_id) {
            return null;
        }

        return $this->purchaseItem?->purchase;
    }

    /**
     * Units already sold/consumed via POS or adjustments.
     */
    public function qtySold(): int
    {
        return max(0, (int) $this->qty_in - max(0, (int) $this->qty_remaining));
    }

    /**
     * Effective cumulative units taken out of the warehouse carton.
     * Ensures direct POS sales are automatically accounted as having left the carton.
     */
    public function effectiveTakenFromBox(): int
    {
        $qtyIn = max(0, (int) $this->qty_in);

        return min($qtyIn, max((int) $this->qty_taken_from_box, $this->qtySold()));
    }

    /**
     * Physical units still remaining inside the warehouse carton.
     */
    public function qtyInWarehouseBox(): int
    {
        return max(0, (int) $this->qty_in - $this->effectiveTakenFromBox());
    }

    /**
     * Unsold units already moved from the warehouse carton onto the display fridge/shelf.
     */
    public function qtyOnDisplay(): int
    {
        return max(0, $this->effectiveTakenFromBox() - $this->qtySold());
    }

    /**
     * @return array{key: string, label: string, status_class: string}
     */
    public function boxStatusMeta(): array
    {
        $qtyInBox = $this->qtyInWarehouseBox();
        $qtyIn = max(0, (int) $this->qty_in);

        if ($qtyInBox <= 0) {
            return [
                'key' => 'empty_box',
                'label' => 'Dus Habis (Semua di Display)',
                'status_class' => 'is-muted',
            ];
        }

        if ($this->effectiveTakenFromBox() > 0 && $qtyInBox < $qtyIn) {
            return [
                'key' => 'partial_display',
                'label' => 'Dus Terbuka · Sebagian di Display',
                'status_class' => 'is-warning',
            ];
        }

        return [
            'key' => 'in_warehouse',
            'label' => 'Utuh di Gudang',
            'status_class' => 'is-info',
        ];
    }

    /**
     * Older active batches of the same product that still contain units inside warehouse cartons.
     *
     * @return Collection<int, StockBatch>
     */
    public function blockingOlderWarehouseBatches(): Collection
    {
        return static::query()
            ->where('product_id', $this->product_id)
            ->where('qty_remaining', '>', 0)
            ->whereColumn('qty_taken_from_box', '<', 'qty_in')
            ->where(function ($query) {
                $query->where('batch_date', '<', $this->batch_date)
                    ->orWhere(function ($sameDayQuery) {
                        $sameDayQuery->where('batch_date', $this->batch_date)
                            ->where('id', '<', $this->id);
                    });
            })
            ->orderBy('batch_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Render a crisp inline SVG QR code pointing to the given URL.
     */
    public static function generateQrSvg(string $url): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'eccLevel' => EccLevel::M,
            'quietzoneSize' => 2,
            'cssClass' => 'batch-qr-svg',
        ]);

        return (new QRCode($options))->render($url);
    }
}
