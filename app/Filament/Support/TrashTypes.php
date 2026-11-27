<?php

namespace App\Filament\Support;

use App\Enums\Role;
use App\Filament\Resources\Banners\BannerResource;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\BundleOffers\BundleOfferResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\DeliveryZones\DeliveryZoneResource;
use App\Filament\Resources\Faqs\FaqResource;
use App\Filament\Resources\NewsletterCampaigns\NewsletterCampaignResource;
use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ProductAttributes\ProductAttributeResource;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Filament\Resources\QuantityOffers\QuantityOfferResource;
use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\BundleOffer;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\DeliveryZone;
use App\Models\Faq;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\ProductAttribute;
use App\Models\Promotion;
use App\Models\QuantityOffer;
use App\Models\Testimonial;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What the back-office "Corbeille" (App\Filament\Pages\Trash) holds, type by type: the model, the resource whose
 * permission it needs, how an element is named, and whether it may be deleted for good. Orders and team accounts
 * are only restored there: they were always kept (accounting, audit log), never deleted for good.
 */
class TrashTypes
{
    /**
     * @return array<string, array{label: string, model: class-string<Model>, resource: class-string, name: Closure(Model): string, detail?: Closure(Model): ?string, final: bool, scope?: Closure(Builder): Builder}>
     */
    public static function all(): array
    {
        return [
            'categories' => self::type('Catégories', Category::class, CategoryResource::class, fn (Category $record) => $record->name),
            'brands' => self::type('Marques', Brand::class, BrandResource::class, fn (Brand $record) => $record->name),
            'attributes' => self::type('Attributs', ProductAttribute::class, ProductAttributeResource::class, fn (ProductAttribute $record) => $record->name),
            'quantity_offers' => self::type('Offres de quantité', QuantityOffer::class, QuantityOfferResource::class, fn (QuantityOffer $record) => $record->name),
            'bundles' => self::type('Bundles', BundleOffer::class, BundleOfferResource::class, fn (BundleOffer $record) => $record->name),
            'promotions' => self::type('Offres spéciales', Promotion::class, PromotionResource::class, fn (Promotion $record) => $record->title),
            'coupons' => self::type('Codes promo', Coupon::class, CouponResource::class, fn (Coupon $record) => (string) $record->valueBeforeTrash('code')),
            'orders' => [
                ...self::type('Commandes', Order::class, OrderResource::class, fn (Order $record) => $record->number, fn (Order $record) => $record->customer_name),
                'final' => false,
            ],
            'zones' => self::type('Zones de livraison', DeliveryZone::class, DeliveryZoneResource::class, fn (DeliveryZone $record) => $record->name),
            'banners' => self::type('Bannières', Banner::class, BannerResource::class, fn (Banner $record) => $record->title ?: ($record->subtitle ?: 'Bannière n° '.$record->getKey()), fn (Banner $record) => $record->highlight),
            'faqs' => self::type('Questions fréquentes', Faq::class, FaqResource::class, fn (Faq $record) => $record->question),
            'testimonials' => self::type('Témoignages', Testimonial::class, TestimonialResource::class, fn (Testimonial $record) => $record->author_name, fn (Testimonial $record) => Str::limit((string) $record->content, 80)),
            'messages' => self::type('Messages', ContactMessage::class, ContactMessageResource::class, fn (ContactMessage $record) => $record->name, fn (ContactMessage $record) => $record->subject),
            'campaigns' => self::type('Campagnes e-mail', NewsletterCampaign::class, NewsletterCampaignResource::class, fn (NewsletterCampaign $record) => $record->subject),
            'subscribers' => self::type('Abonnés newsletter', NewsletterSubscriber::class, NewsletterSubscriberResource::class, fn (NewsletterSubscriber $record) => (string) $record->valueBeforeTrash('email')),
            'team' => [
                ...self::type('Équipe', User::class, UserResource::class, fn (User $record) => $record->name, fn (User $record) => $record->email),
                'final' => false,
                // Team accounts only: a customer who erased their account is not someone to bring back.
                'scope' => fn (Builder $query) => $query->role(array_map(fn (Role $role) => $role->value, Role::panelRoles())),
            ],
        ];
    }

    /**
     * The types the signed-in member may manage: those whose elements they may delete.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function available(): array
    {
        return array_filter(self::all(), fn (array $type) => $type['resource']::canDeleteAny());
    }

    public static function query(string $key): Builder
    {
        $type = self::all()[$key];
        $query = $type['model']::onlyTrashed()->with('deletedBy');

        return isset($type['scope']) ? ($type['scope'])($query) : $query;
    }

    public static function count(string $key): int
    {
        return self::query($key)->count();
    }

    /**
     * @param  class-string<Model>  $model
     * @param  class-string  $resource
     * @return array<string, mixed>
     */
    private static function type(string $label, string $model, string $resource, Closure $name, ?Closure $detail = null): array
    {
        return ['label' => $label, 'model' => $model, 'resource' => $resource, 'name' => $name, 'detail' => $detail, 'final' => true];
    }
}
