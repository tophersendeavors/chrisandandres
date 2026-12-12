create or replace function public.ca_burger_recipe_is_complete(p_ingredients jsonb,p_instructions jsonb)
returns boolean language plpgsql immutable set search_path=pg_catalog
as $$
declare ingredient jsonb; instruction jsonb;
begin
  if jsonb_typeof(p_ingredients)<>'array' or jsonb_array_length(p_ingredients)=0
     or jsonb_typeof(p_instructions)<>'array' or jsonb_array_length(p_instructions)=0 then return false; end if;
  for ingredient in select value from jsonb_array_elements(p_ingredients) loop
    if jsonb_typeof(ingredient)<>'object' or coalesce(ingredient->>'name','')=''
       or coalesce(ingredient->>'quantity','')='' or coalesce(ingredient->>'unit','')='' then return false; end if;
  end loop;
  for instruction in select value from jsonb_array_elements(p_instructions) loop
    if jsonb_typeof(instruction)<>'string' or btrim(instruction#>>'{}')='' then return false; end if;
  end loop;
  return true;
end;
$$;
revoke all on function public.ca_burger_recipe_is_complete(jsonb,jsonb) from public;
grant execute on function public.ca_burger_recipe_is_complete(jsonb,jsonb) to authenticated;
alter table public.chrisandandres_burgers drop constraint if exists ca_burger_recipe_complete;
alter table public.chrisandandres_burgers add constraint ca_burger_recipe_complete
  check (not recipe_published or public.ca_burger_recipe_is_complete(ingredients,instructions));
