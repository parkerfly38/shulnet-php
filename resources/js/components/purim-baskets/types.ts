export interface Person {
    id: number;
    name: string;
}

export interface Campaign {
    id: number;
    name: string;
    price: string;
    /** The most one sender pays; null for no limit. */
    all_price: string | null;
    /** The last day to order, YYYY-MM-DD. */
    closes_on: string;
    /** Members can order now. */
    takes_orders: boolean;
    /** Returned baskets are matched and senders invoiced. */
    is_closed: boolean;
}

export interface OrderDraft {
    card_name: string;
    send_to_all: boolean;
    reciprocate: boolean;
    recipient_ids: number[];
}

/** What a number of baskets costs. Must agree with App\Services\PurimBaskets\BasketPrice. */
export function basketTotal(campaign: Pick<Campaign, 'price' | 'all_price'>, people: number): number {
    const total = (Math.round(Number(campaign.price) * 100) * people) / 100;
    return campaign.all_price === null ? total : Math.min(total, Number(campaign.all_price));
}

/** "Wednesday, March 10, 2027", in the reader's language. The date is a calendar day, so no time zone applies. */
export function formatDay(date: string, locale: string): string {
    return new Date(`${date}T00:00:00`).toLocaleDateString(locale, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
}
