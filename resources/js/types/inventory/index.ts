export type InventoryStock = {
    status: 'known' | 'missing' | 'duplicate' | 'inactive' | 'unknown';
    quantity: string | null;
    unit: string | null;
    price: string | null;
};

export type InventoryPageProps = {
    connections: { id: number; name: string; system: string }[];
    warehouses: {
        id: number;
        name: string;
        include_in_total: boolean;
        is_price_reference: boolean;
    }[];
    filters: { connection: number | null; warehouse: number | null; q: string };
    snapshot_at: string | null;
    stale: boolean;
    price_reference: string | null;
    products: {
        data: {
            id: number;
            code: string;
            name: string;
            stocks: Record<string, InventoryStock>;
            total: string | null;
            reference_price: string | null;
        }[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};
