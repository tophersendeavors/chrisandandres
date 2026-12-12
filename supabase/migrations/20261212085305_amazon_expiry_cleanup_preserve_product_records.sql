alter table public.chrisandandres_shop_products
  add column if not exists amazon_data_snapshot jsonb not null default '{}'::jsonb,
  add column if not exists amazon_data_cleared boolean not null default false,
  add column if not exists amazon_was_published boolean not null default false;

update public.chrisandandres_shop_products
set amazon_data_snapshot = jsonb_build_object(
  'name', name, 'brand', brand, 'image_url', image_url, 'image_alt', image_alt,
  'product_url', product_url, 'price', price, 'currency', currency
),
amazon_was_published = published
where amazon_asin is not null and amazon_data_snapshot = '{}'::jsonb;

create or replace function public.ca_cleanup_expired_amazon_products()
returns integer
language plpgsql
security definer
set search_path = public, pg_temp
as $$
declare
  p public.chrisandandres_shop_products%rowtype;
  affected integer := 0;
  cleared_fields text[];
begin
  for p in
    select *
    from public.chrisandandres_shop_products
    where amazon_asin is not null
      and amazon_data_expires_at is not null
      and amazon_data_expires_at <= now()
      and not amazon_data_cleared
    order by amazon_data_expires_at
    for update skip locked
  loop
    cleared_fields := array[]::text[];
    if p.name is not distinct from p.amazon_data_snapshot->>'name' then cleared_fields := array_append(cleared_fields, 'name'); end if;
    if p.brand is not distinct from p.amazon_data_snapshot->>'brand' then cleared_fields := array_append(cleared_fields, 'brand'); end if;
    if p.image_url is not distinct from p.amazon_data_snapshot->>'image_url' then cleared_fields := array_append(cleared_fields, 'image_url'); end if;
    if p.image_alt is not distinct from p.amazon_data_snapshot->>'image_alt' then cleared_fields := array_append(cleared_fields, 'image_alt'); end if;
    if p.product_url is not distinct from p.amazon_data_snapshot->>'product_url' then cleared_fields := array_append(cleared_fields, 'product_url'); end if;
    if p.price is not distinct from nullif(p.amazon_data_snapshot->>'price','')::numeric then cleared_fields := array_append(cleared_fields, 'price'); end if;
    if p.currency is not distinct from p.amazon_data_snapshot->>'currency' then cleared_fields := array_append(cleared_fields, 'currency'); end if;

    update public.chrisandandres_shop_products
    set name = case when name is not distinct from amazon_data_snapshot->>'name' then '' else name end,
        brand = case when brand is not distinct from amazon_data_snapshot->>'brand' then '' else brand end,
        image_url = case when image_url is not distinct from amazon_data_snapshot->>'image_url' then '' else image_url end,
        image_alt = case when image_alt is not distinct from amazon_data_snapshot->>'image_alt' then '' else image_alt end,
        product_url = case when product_url is not distinct from amazon_data_snapshot->>'product_url' then '' else product_url end,
        price = case when price is not distinct from nullif(amazon_data_snapshot->>'price','')::numeric then null else price end,
        currency = case when currency is not distinct from amazon_data_snapshot->>'currency' then '' else currency end,
        amazon_was_published = amazon_was_published or published,
        published = false,
        amazon_data_snapshot = '{}'::jsonb,
        amazon_refreshed_at = null,
        amazon_data_cleared = true,
        updated_at = now()
    where id = p.id and not amazon_data_cleared;

    if found then
      insert into public.chrisandandres_amazon_events(event_type, message, metadata)
      values ('expired_data_cleared', 'Expired Amazon product data cleared; product record retained and hidden pending refresh.',
        jsonb_build_object('product_id', p.id, 'asin', p.amazon_asin, 'cleared_fields', cleared_fields, 'expired_at', p.amazon_data_expires_at));
      affected := affected + 1;
    end if;
  end loop;
  return affected;
end;
$$;

revoke all on function public.ca_cleanup_expired_amazon_products() from public, anon, authenticated;
grant execute on function public.ca_cleanup_expired_amazon_products() to postgres, service_role;

select cron.unschedule(jobid)
from cron.job
where jobname = 'chrisandandres-amazon-expiry-mark-stale';