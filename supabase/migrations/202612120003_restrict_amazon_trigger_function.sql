revoke all on function public.ca_queue_amazon_recipe_discovery() from public, anon, authenticated;
grant execute on function public.ca_queue_amazon_recipe_discovery() to postgres, service_role;