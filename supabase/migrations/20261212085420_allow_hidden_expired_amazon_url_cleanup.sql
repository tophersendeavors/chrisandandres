alter table public.chrisandandres_shop_products drop constraint if exists shop_product_url_https;
alter table public.chrisandandres_shop_products add constraint shop_product_url_https
check (product_url ~ '^https://' or (product_url = '' and amazon_asin is not null and published = false));