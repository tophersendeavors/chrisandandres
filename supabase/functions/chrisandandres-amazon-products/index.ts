import "jsr:@supabase/functions-js/edge-runtime.d.ts";
import { createClient } from "npm:@supabase/supabase-js@2";

const cors = { "Access-Control-Allow-Origin": "*", "Access-Control-Allow-Headers": "authorization, x-client-info, apikey, content-type", "Access-Control-Allow-Methods": "POST, OPTIONS" };
const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status, headers: { ...cors, "Content-Type": "application/json", "Cache-Control": "no-store" } });
const OWNER = "chris@chrisandandres.com";
const HOMEPAGE: Record<string, {title:string; technique:string}> = {
  eggs: { title: "Eggs Benedict", technique: "toast English muffins; warm plant-based egg; wilt spinach in a small pan" },
  wraps: { title: "Chicken Caesar Wraps", technique: "cook plant-based chicken; toss salad; roll tortillas" },
  lomo: { title: "Peruvian Lomo Saltado", technique: "cook rice; bake or air-fry fries; sear steak in a hot pan; stir-fry vegetables" },
  mousse: { title: "Chocolate Mousse", technique: "melt chocolate; blend tofu smooth; chill in glasses" }
};

Deno.serve(async (req: Request) => {
  if (req.method === "OPTIONS") return new Response("ok", { headers: cors });
  if (req.method !== "POST") return json({ error: "POST required" }, 405);
  const url = Deno.env.get("SUPABASE_URL")!;
  const service = Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")!;
  const auth = req.headers.get("Authorization") || "";
  const token = auth.replace(/^Bearer\s+/i, "");
  const userResponse = await fetch(url + "/auth/v1/user", { headers: { apikey: service, Authorization: "Bearer " + token } });
  const user = userResponse.ok ? await userResponse.json() : null;
  const body = await req.json().catch(() => ({}));
  let op = String(body.op || "");
  const adminOps = ["status","settings","verify_credentials","scan_all","discover","process_queue","review","import_draft","dismiss","refresh_products","history","unpublish"];
  const db = createClient(url, service, { auth: { persistSession: false } });
  let workerAuthorized = false;
  if (op === "worker") {
    const { data: workerRow } = await db.from("chrisandandres_amazon_worker_key").select("token").eq("id",true).maybeSingle();
    workerAuthorized = !!workerRow?.token && body.worker_secret === workerRow.token;
  }
  if (adminOps.includes(op) && user?.email?.toLowerCase() !== OWNER) return json({ error: "Owner access required." }, 403);
  if (op === "worker" && !workerAuthorized) return json({ error:"Worker authorization failed." },403);
  const { data: settingsRow } = await db.from("chrisandandres_amazon_settings").select("*").eq("id", true).maybeSingle();
  const settings = settingsRow || { tracking_id: "chrisandandres-20", marketplace: "www.amazon.com", automatic_discovery: false, automatic_publishing: false, mobile_site_approval: false, agent_data_use_approval: false, api_eligibility_confirmed: false };
  const gate = settings.mobile_site_approval && settings.agent_data_use_approval && settings.api_eligibility_confirmed;
  const credentials = ["AMAZON_CREDENTIAL_ID","AMAZON_CREDENTIAL_SECRET","AMAZON_CREDENTIAL_VERSION"].every(k => !!Deno.env.get(k));
  const readiness = { approvals_ready: gate, credentials_present: credentials, eligible: settings.api_eligibility_confirmed, ready: gate && credentials };
  if (op === "worker") {
    if (!readiness.ready) return json({ skipped:true, reason:"Amazon approvals, eligibility, or credentials are not ready." });
    op = settings.automatic_discovery ? "process_queue" : "refresh_products";
    body.limit = 2;
  }
  const log = async (type: string, message: string, job_id: string | null = null, metadata: Record<string,unknown> = {}) => { await db.from("chrisandandres_amazon_events").insert({ job_id, event_type:type, message, metadata }); };
  let cachedAccessToken:string|null=null, tokenExpiresAt=0;
  const makeToken = async () => {
    if (cachedAccessToken && Date.now() < tokenExpiresAt) return cachedAccessToken;
    if (!readiness.ready) throw new Error("Amazon API is disabled until written mobile-site and agent-data approvals, API eligibility, and all three server secrets are confirmed.");
    const version = Deno.env.get("AMAZON_CREDENTIAL_VERSION")!;
    const host = version.startsWith("3.3") ? "https://api.amazon.co.jp" : version.startsWith("3.2") ? "https://api.amazon.co.uk" : "https://api.amazon.com";
    const form = new URLSearchParams({ grant_type:"client_credentials", client_id:Deno.env.get("AMAZON_CREDENTIAL_ID")!, client_secret:Deno.env.get("AMAZON_CREDENTIAL_SECRET")!, scope:"creatorsapi::default" });
    const response = await fetch(host + "/auth/o2/token", { method:"POST", headers:{ "Content-Type":"application/x-www-form-urlencoded" }, body:form });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.access_token) throw new Error("Amazon authentication failed (" + response.status + "). Check Creators API credential version and access.");
    cachedAccessToken = data.access_token as string; tokenExpiresAt = Date.now() + Math.max(60, Number(data.expires_in || 3600)-120) * 1000; return cachedAccessToken;
  };
  const amazon = async (path: string, payload: Record<string,unknown>) => {
    const access = await makeToken();
    const response = await fetch("https://creatorsapi.amazon/catalog/v1/" + path, { method:"POST", headers:{ "Content-Type":"application/json", "Authorization":"Bearer " + access, "x-marketplace":"www.amazon.com", "User-Agent":"Agent/ChrisAndAndresAmazonShopAgent" }, body:JSON.stringify(payload) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || data.errors?.length) throw new Error("Amazon catalog request failed (" + response.status + ").");
    return data;
  };
  const resources = ["images.primary.medium","itemInfo.title","itemInfo.byLineInfo","itemInfo.features","offersV2.listings.price"];
  const amount = (value: any) => value ? Number(String(value).replace(/[^0-9.]/g,"")) || null : null;
  const toPreview = (item: any) => ({ asin:item.asin, name:item.itemInfo?.title?.displayValue || "", brand:item.itemInfo?.byLineInfo?.brand?.displayValue || "", image_url:item.images?.primary?.medium?.url || "", product_url:item.detailPageURL || ("https://www.amazon.com/dp/"+item.asin+"?tag="+settings.tracking_id), price:item.offersV2?.listings?.[0]?.price?.money?.displayAmount || null, currency:item.offersV2?.listings?.[0]?.price?.money?.currencyCode || "USD", features:(item.itemInfo?.features?.displayValues || []).slice(0,4) });
  const snapshotFor = (data: any) => ({ name:data.name, brand:data.brand, image_url:data.image_url, image_alt:data.name+" on Amazon", product_url:data.product_url, price:amount(data.price), currency:data.currency || "USD" });
  const getRecipe = async (type: string, key: string) => {
    if (type === "homepage") return { title:HOMEPAGE[key]?.title || "", technique:HOMEPAGE[key]?.technique || "" };
    if (type === "meal_plan") {
      const [weekStart, mealId] = key.split(":");
      const { data } = await db.from("chrisandandres_meal_plans").select("week_start,plan").eq("week_start",weekStart).eq("status","published").maybeSingle();
      if (!data) return null;
      const meals = (data.plan?.days || []).flatMap((d:any,di:number)=>(d.meals||[]).map((m:any,mi:number)=>({ ...m, id:di+"-"+mi })));
      const meal = meals.find((m:any)=>m.id===mealId);
      if (!meal) return null;
      return { title:meal.title, technique:(meal.instructions||[]).join("; "), ingredients:(meal.ingredients||[]).map((i:any)=>i.name).join(", ") };
    }
    if (type === "burger") {
      const { data } = await db.from("chrisandandres_burgers").select("burger_name,ingredients,instructions,description").eq("id",key).eq("status","published").eq("recipe_published",true).maybeSingle();
      return data ? { title:data.burger_name, technique:(data.instructions||[]).map((i:any)=>typeof i==="string"?i:i.instruction||"").join("; "), ingredients:JSON.stringify(data.ingredients||[]) } : null;
    }
    return null;
  };
  const keywordsFor = (recipe:any) => {
    const text = ((recipe?.technique||"")+" "+(recipe?.ingredients||"")).toLowerCase();
    const terms = new Set<string>();
    if (/blend|puree/.test(text)) terms.add("high speed blender");
    if (/air.?fry/.test(text)) terms.add("air fryer");
    if (/bake|roast|oven/.test(text)) terms.add("rimmed baking sheet");
    if (/skillet|sear|sauté|saute|char|pan-fry|stir-fry/.test(text)) terms.add("stainless steel skillet");
    if (/pot|boil|simmer|rice/.test(text)) terms.add("saucepan with lid");
    if (/grill|skewer|thread onto/.test(text)) terms.add("grill pan skewers");
    if (/toast|muffin|bagel/.test(text)) terms.add("toaster");
    if (/roll tortilla|wrap/.test(text)) terms.add("cutting board chef knife");
    if (/melt chocolate/.test(text)) terms.add("heatproof mixing bowl");
    if (/chill|refrigerat/.test(text)) terms.add("glass meal prep containers");
    if (!terms.size) terms.add("kitchen cooking utensils");
    return [...terms].slice(0,3);
  };
  try {
    if (op === "status") {
      const [{ count:products=0 },{ count:queued=0 },{ count:candidates=0 }] = await Promise.all([
        db.from("chrisandandres_shop_products").select("id",{count:"exact",head:true}).not("amazon_asin","is",null),
        db.from("chrisandandres_amazon_discovery_jobs").select("id",{count:"exact",head:true}).eq("status","queued"),
        db.from("chrisandandres_amazon_candidates").select("id",{count:"exact",head:true}).eq("status","review")
      ]);
      return json({ settings, readiness, products, queued, candidates });
    }
    if (op === "settings") {
      const allowed = ["automatic_discovery","automatic_publishing","mobile_site_approval","agent_data_use_approval","api_eligibility_confirmed"];
      const patch:Record<string,unknown> = { updated_at:new Date().toISOString(), updated_by:OWNER };
      for (const k of allowed) if (typeof body[k] === "boolean") patch[k]=body[k];
      if (patch.automatic_publishing === true && !(settings.mobile_site_approval && settings.agent_data_use_approval && settings.api_eligibility_confirmed)) return json({error:"Automatic publishing is locked until the required approvals and API eligibility are confirmed."},409);
      const { data,error } = await db.from("chrisandandres_amazon_settings").update(patch).eq("id",true).select().single();
      if (error) throw error;
      await log("settings_updated","Amazon automation settings changed.");
      return json({settings:data,readiness});
    }
    if (op === "verify_credentials") {
      if (!readiness.ready) return json({error:"Amazon API verification is gated; no Amazon request was made.",readiness},423);
      const response=await amazon("searchItems",{keywords:"stainless steel skillet",marketplace:"www.amazon.com",partnerTag:settings.tracking_id,itemCount:1,resources:["itemInfo.title"]});
      const count=(response.searchResult?.items||[]).length;
      await log("api_verified","Amazon authentication and product search succeeded.",null,{match_count:count});
      return json({authenticated:true,search_access:true,match_count:count});
    }
    if (op === "scan_all") {
      if (!readiness.ready) return json({error:"Discovery is gated; no Amazon request was made.",readiness},423);
      const jobs:any[] = Object.entries(HOMEPAGE).map(([k,v])=>({job_type:"recipe",recipe_type:"homepage",recipe_key:k,recipe_title:v.title}));
      const {data:plans}=await db.from("chrisandandres_meal_plans").select("week_start,plan").eq("status","published");
      for (const p of plans||[]) for (const [di,d] of (p.plan?.days||[]).entries()) for (const [mi,m] of (d.meals||[]).entries()) jobs.push({job_type:"recipe",recipe_type:"meal_plan",recipe_key:p.week_start+":"+di+"-"+mi,recipe_title:m.title});
      const {data:burgers}=await db.from("chrisandandres_burgers").select("id,burger_name").eq("status","published").eq("recipe_published",true);
      for (const b of burgers||[]) jobs.push({job_type:"recipe",recipe_type:"burger",recipe_key:b.id,recipe_title:b.burger_name});
      const {data:inserted,error}=await db.from("chrisandandres_amazon_discovery_jobs").insert(jobs.map(j=>({...j,status:"queued",requested_by:OWNER}))).select("id");
      if(error) throw error;
      await log("scan_queued","Queued "+jobs.length+" recipe sources for discovery.");
      return json({queued:jobs.length,ids:inserted?.map((x:any)=>x.id)});
    }
    if (op === "discover") {
      if (!readiness.ready) return json({error:"Discovery is gated; no Amazon request was made.",readiness},423);
      const type=String(body.recipe_type||""), key=String(body.recipe_key||"");
      const recipe=await getRecipe(type,key);
      if(!recipe) return json({error:"Recipe source not found or not published."},404);
      const {data:job,error}=await db.from("chrisandandres_amazon_discovery_jobs").insert({job_type:"recipe",recipe_type:type,recipe_key:key,recipe_title:recipe.title,status:"queued",requested_by:OWNER}).select().single();
      if(error) throw error;
      await log("recipe_queued","Recipe queued for product discovery.",job.id);
      return json({job});
    }
    if (op === "process_queue") {
      if (!readiness.ready || (!settings.automatic_discovery && !body.manual)) return json({error:"Turn on automatic discovery or request a manual run, and clear the approval gates before processing.",readiness},423);
      const {data:jobs}=await db.from("chrisandandres_amazon_discovery_jobs").select("*").eq("status","queued").order("created_at").limit(Math.min(Math.max(Number(body.limit)||2,1),3));
      const output:any[]=[];
      for (const job of jobs||[]) {
        await db.from("chrisandandres_amazon_discovery_jobs").update({status:"running"}).eq("id",job.id);
        try {
          const recipe=await getRecipe(job.recipe_type,job.recipe_key);
          if(!recipe) throw new Error("Published recipe source could not be loaded.");
          const found:any[]=[];
          for (const keyword of keywordsFor(recipe)) {
            const response=await amazon("searchItems",{keywords:keyword,marketplace:"www.amazon.com",partnerTag:settings.tracking_id,itemCount:5,minReviewsRating:4,sortBy:"Relevance",resources});
            for (const item of response.searchResult?.items||[]) found.push(item);
          }
          const unique=[...new Map(found.filter(x=>x.asin).map(x=>[x.asin,x])).values()];
          for(const item of unique) {
            await db.from("chrisandandres_amazon_candidates").upsert({asin:item.asin,recipe_type:job.recipe_type,recipe_key:job.recipe_key,recipe_title:recipe.title,status:"review",updated_at:new Date().toISOString()},{onConflict:"asin,recipe_type,recipe_key",ignoreDuplicates:true});
          }
          const previews=unique.map(toPreview);
          await db.from("chrisandandres_amazon_discovery_jobs").update({status:"completed",result_count:unique.length,finished_at:new Date().toISOString()}).eq("id",job.id);
          await log("discovery_completed","Found "+unique.length+" candidate ASINs.",job.id,{asins:unique.map(x=>x.asin)});
          output.push({job_id:job.id,title:recipe.title,candidates:previews});
        } catch(error) {
          await db.from("chrisandandres_amazon_discovery_jobs").update({status:"failed",error_message:String(error).slice(0,500),finished_at:new Date().toISOString()}).eq("id",job.id);
          await log("discovery_failed","Recipe discovery failed.",job.id,{reason:String(error).slice(0,300)});
          output.push({job_id:job.id,error:String(error).slice(0,300)});
        }
      }
      return json({processed:output.length,results:output});
    }
    if (op === "review") {
      if (!readiness.ready) return json({error:"Product data review is gated.",readiness},423);
      const {data:candidates,error}=await db.from("chrisandandres_amazon_candidates").select("*").eq("status","review").order("created_at",{ascending:false}).limit(50);
      if(error) throw error;
      const asins=[...new Set((candidates||[]).map((x:any)=>x.asin))];
      const data=asins.length?await amazon("getItems",{itemIds:asins,marketplace:"www.amazon.com",partnerTag:settings.tracking_id,resources}):{itemsResult:{items:[]}};
      const items=new Map((data.itemsResult?.items||[]).map((item:any)=>[item.asin,toPreview(item)]));
      return json({candidates:(candidates||[]).map((c:any)=>({...c,product:items.get(c.asin)||null}))});
    }
    if (op === "import_draft") {
      if (!readiness.ready) return json({error:"Import is gated.",readiness},423);
      const asin=String(body.asin||"").toUpperCase();
      if(!/^[A-Z0-9]{10}$/.test(asin)) return json({error:"Invalid ASIN."},400);
      const {data:exists}=await db.from("chrisandandres_shop_products").select("id").eq("amazon_asin",asin).maybeSingle();
      if(exists) return json({error:"This ASIN is already in the product catalog."},409);
      const data=await amazon("getItems",{itemIds:[asin],marketplace:"www.amazon.com",partnerTag:settings.tracking_id,resources});
      const item=data.itemsResult?.items?.[0];
      if(!item) return json({error:"Amazon returned no current item for this ASIN."},404);
      const info=toPreview(item);
      const {data:category}=await db.from("chrisandandres_shop_categories").select("id").eq("active",true).order("sort_order").limit(1).maybeSingle();
      if(!category) return json({error:"Create an active shop category before importing products."},409);
      const expiry=new Date(Date.now()+22*60*60*1000).toISOString();
      const recipeTitle=String(body.recipe_title||"the recipe");
      const recipeTool=String(body.recipe_tool||"kitchen preparation");
      const english="A possible match for "+recipeTitle+" because its instructions call for "+recipeTool+". Confirm current listing details before purchase.";
      const spanish="Una posible opción para preparar "+recipeTitle+", ya que la receta requiere "+recipeTool+". Revisa los detalles actuales antes de comprar.";
      const {data:product,error}=await db.from("chrisandandres_shop_products").insert({
        name:info.name,brand:info.brand,description:english,description_en:english,description_es:spanish,image_url:info.image_url,image_alt:info.name+" on Amazon",
        category_id:category.id,personal_pick:"none",recommendation:"",retailer:"Amazon",product_url:info.product_url,
        price:amount(info.price),currency:info.currency || "USD",published:false,featured:false,amazon_asin:asin,amazon_refreshed_at:new Date().toISOString(),amazon_data_expires_at:expiry,amazon_data_snapshot:snapshotFor(info),amazon_data_cleared:false,amazon_was_published:false
      }).select().single();
      if(error) throw error;
      const c=body.candidate_id?await db.from("chrisandandres_amazon_candidates").update({status:"imported",updated_at:new Date().toISOString()}).eq("id",body.candidate_id):null;
      const r=body.recipe_type&&body.recipe_key?await db.from("chrisandandres_recipe_products").upsert({product_id:product.id,recipe_type:body.recipe_type,recipe_key:body.recipe_key,recipe_title:String(body.recipe_title||"Recipe")},{onConflict:"product_id,recipe_type,recipe_key"}):null;
      await log("draft_imported","Amazon item imported as unpublished draft.",null,{asin});
      return json({product_id:product.id,expires_at:expiry});
    }
    if (op === "dismiss") {
      const {error}=await db.from("chrisandandres_amazon_candidates").update({status:"dismissed",updated_at:new Date().toISOString()}).eq("id",body.id);
      if(error) throw error;
      await log("candidate_dismissed","Candidate dismissed.");
      return json({ok:true});
    }
    if (op === "refresh_products") {
      if (!readiness.ready) return json({error:"Refresh is gated.",readiness},423);
      const cutoff=body.force ? new Date(Date.now()+365*24*60*60*1000).toISOString() : new Date(Date.now()+2*60*60*1000).toISOString();
      const {data:products}=await db.from("chrisandandres_shop_products").select("id,amazon_asin,amazon_was_published,amazon_data_cleared,updated_at").not("amazon_asin","is",null).lte("amazon_data_expires_at",cutoff).limit(body.force ? 10 : 3);
      const results:any[]=[];
      for(const p of products||[]) {
        try {
          const result=await amazon("getItems",{itemIds:[p.amazon_asin],marketplace:"www.amazon.com",partnerTag:settings.tracking_id,resources});
          const item=result.itemsResult?.items?.[0];
          if(!item){await log("product_refresh_failed","Amazon returned no current item during refresh.",null,{asin:p.amazon_asin});results.push({asin:p.amazon_asin,updated:false});continue}
          const d=toPreview(item), expiry=new Date(Date.now()+22*60*60*1000).toISOString();
          const patch:Record<string,unknown> = {name:d.name,brand:d.brand,image_url:d.image_url,image_alt:d.name+" on Amazon",product_url:d.product_url,price:amount(d.price),currency:d.currency || "USD",amazon_refreshed_at:new Date().toISOString(),amazon_data_expires_at:expiry,amazon_data_snapshot:snapshotFor(d),amazon_data_cleared:false,updated_at:new Date().toISOString()};
          const canRestore = !!(d.name && d.image_url);
          if(p.amazon_was_published && canRestore){patch.published=true;patch.amazon_was_published=false}
          const {data:updated,error}=await db.from("chrisandandres_shop_products").update(patch).eq("id",p.id).eq("amazon_asin",p.amazon_asin).eq("updated_at",p.updated_at).select("id").maybeSingle();
          if(error) throw error;
          if(!updated){await log("product_refresh_skipped","Product changed during API refresh; no catalog fields were overwritten.",null,{asin:p.amazon_asin});results.push({asin:p.amazon_asin,updated:false,skipped:true});continue}
          if(p.amazon_was_published && !canRestore) await log("product_refresh_incomplete","Fresh API data did not include required title and image; product remains hidden.",null,{asin:p.amazon_asin});
          results.push({asin:p.amazon_asin,updated:true,published:!!(p.amazon_was_published && canRestore)});
        }catch(e){await log("product_refresh_failed","Amazon product refresh failed.",null,{asin:p.amazon_asin,reason:String(e).slice(0,200)});results.push({asin:p.amazon_asin,updated:false,error:String(e).slice(0,200)})}
      }
      await log("products_refreshed","Attempted refresh for "+results.length+" catalog products.",null,{count:results.length});
      return json({results});
    }
    if (op === "unpublish") {
      const {error}=await db.from("chrisandandres_shop_products").update({published:false,updated_at:new Date().toISOString()}).eq("id",body.product_id);
      if(error) throw error;
      await log("product_unpublished","Product unpublished.",null,{product_id:body.product_id});
      return json({ok:true});
    }
    if (op === "history") {
      const [{data:jobs},{data:events},{data:candidates}]=await Promise.all([
        db.from("chrisandandres_amazon_discovery_jobs").select("*").order("created_at",{ascending:false}).limit(100),
        db.from("chrisandandres_amazon_events").select("*").order("created_at",{ascending:false}).limit(100),
        db.from("chrisandandres_amazon_candidates").select("*").eq("status","review").order("created_at",{ascending:false}).limit(100)
      ]);
      return json({jobs,events,candidates});
    }
    return json({error:"Unsupported operation."},400);
  } catch (error) {
    return json({error:String(error).slice(0,500)},500);
  }
});