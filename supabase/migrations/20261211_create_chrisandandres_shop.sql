-- Applied to Supabase project wvhnfnmndtnkjrhxfqbf by migration create_chrisandandres_shop.
-- The shop uses isolated chrisandandres_* relations and a dedicated image bucket.
create table if not exists public.chrisandandres_shop_categories (
 id uuid primary key default gen_random_uuid(), slug text not null unique check (slug ~ '^[a-z0-9-]+$'),
 name text not null, description text not null default '', sort_order integer not null default 0,
 active boolean not null default true, created_at timestamptz not null default now(), updated_at timestamptz not null default now()
);
create table if not exists public.chrisandandres_shop_products (
 id uuid primary key default gen_random_uuid(), name text not null, brand text not null default '',
 description text not null default '', image_url text not null default '', image_alt text not null default '',
 category_id uuid not null references public.chrisandandres_shop_categories(id) on delete restrict,
 personal_pick text not null default 'none' check(personal_pick in ('none','chris','andres','both')),
 recommendation text not null default '', retailer text not null default '', product_url text not null check(product_url ~ '^https://'),
 featured boolean not null default false, vegan_verified boolean not null default false, sponsored boolean not null default false,
 price numeric(10,2), currency text not null default 'USD', published boolean not null default false, sort_order integer not null default 0,
 created_at timestamptz not null default now(), updated_at timestamptz not null default now()
);
create table if not exists public.chrisandandres_shop_clicks (
 id bigint generated always as identity primary key,
 product_id uuid not null references public.chrisandandres_shop_products(id) on delete cascade,
 category_id uuid references public.chrisandandres_shop_categories(id) on delete set null,
 retailer text not null default '', clicked_at timestamptz not null default now()
);
alter table public.chrisandandres_shop_categories enable row level security;
alter table public.chrisandandres_shop_products enable row level security;
alter table public.chrisandandres_shop_clicks enable row level security;
create index if not exists ca_shop_products_published_order on public.chrisandandres_shop_products(published,featured desc,sort_order);
create index if not exists ca_shop_clicks_date on public.chrisandandres_shop_clicks(clicked_at desc);
drop policy if exists ca_shop_categories_public_read on public.chrisandandres_shop_categories;
create policy ca_shop_categories_public_read on public.chrisandandres_shop_categories for select to anon,authenticated using(active or auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_shop_categories_owner_manage on public.chrisandandres_shop_categories;
create policy ca_shop_categories_owner_manage on public.chrisandandres_shop_categories for all to authenticated using(auth.jwt()->>'email'='chris@chrisandandres.com') with check(auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_shop_products_public_read on public.chrisandandres_shop_products;
create policy ca_shop_products_public_read on public.chrisandandres_shop_products for select to anon,authenticated using(published or auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_shop_products_owner_manage on public.chrisandandres_shop_products;
create policy ca_shop_products_owner_manage on public.chrisandandres_shop_products for all to authenticated using(auth.jwt()->>'email'='chris@chrisandandres.com') with check(auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_shop_clicks_public_insert on public.chrisandandres_shop_clicks;
create policy ca_shop_clicks_public_insert on public.chrisandandres_shop_clicks for insert to anon,authenticated with check(exists(select 1 from public.chrisandandres_shop_products p where p.id=product_id and p.published));
drop policy if exists ca_shop_clicks_owner_read on public.chrisandandres_shop_clicks;
create policy ca_shop_clicks_owner_read on public.chrisandandres_shop_clicks for select to authenticated using(auth.jwt()->>'email'='chris@chrisandandres.com');
insert into public.chrisandandres_shop_categories(slug,name,description,sort_order) values
('our-kitchen','Our Kitchen','Cookware, appliances, utensils and kitchen accessories.',1),
('plant-based-favorites','Plant-Based Favorites','Vegan ingredients, meat alternatives, snacks and specialty foods.',2),
('our-style','Our Style','Clothing, shoes and accessories.',3),
('travel-essentials','Travel Essentials','Luggage, travel accessories and everyday travel products.',4),
('home-lifestyle','Home & Lifestyle','Home accessories and everyday essentials.',5),
('andres-picks','Andrés’ Picks','Products personally selected by Andrés.',6),
('chris-picks','Chris’ Picks','Products personally selected by Chris.',7)
on conflict(slug) do update set name=excluded.name,description=excluded.description,sort_order=excluded.sort_order;
insert into storage.buckets(id,name,public,file_size_limit,allowed_mime_types) values('chrisandandres-shop','chrisandandres-shop',true,8388608,array['image/jpeg','image/png','image/webp','image/avif']) on conflict(id) do update set public=true,file_size_limit=8388608,allowed_mime_types=excluded.allowed_mime_types;
drop policy if exists ca_shop_image_public_read on storage.objects;
create policy ca_shop_image_public_read on storage.objects for select to anon,authenticated using(bucket_id='chrisandandres-shop');
drop policy if exists ca_shop_image_owner_insert on storage.objects;
create policy ca_shop_image_owner_insert on storage.objects for insert to authenticated with check(bucket_id='chrisandandres-shop' and auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_shop_image_owner_update on storage.objects;
create policy ca_shop_image_owner_update on storage.objects for update to authenticated using(bucket_id='chrisandandres-shop' and auth.jwt()->>'email'='chris@chrisandandres.com') with check(bucket_id='chrisandandres-shop' and auth.jwt()->>'email'='chris@chrisandandres.com');
drop policy if exists ca_shop_image_owner_delete on storage.objects;
create policy ca_shop_image_owner_delete on storage.objects for delete to authenticated using(bucket_id='chrisandandres-shop' and auth.jwt()->>'email'='chris@chrisandandres.com');
