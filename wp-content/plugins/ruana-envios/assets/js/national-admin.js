document.addEventListener('DOMContentLoaded', function () {
 const geoNode=document.getElementById('rn-geo');
 const geo=geoNode?JSON.parse(geoNode.textContent):{};
 const all=document.getElementById('rn-all');
 const boxes=Array.from(document.querySelectorAll('input[name="ids[]"]'));
 if(all) all.addEventListener('change',()=>boxes.forEach(b=>{b.checked=all.checked;}));

 document.querySelectorAll('.rn-price').forEach(btn=>btn.addEventListener('click',()=>{
  const row=JSON.parse(btn.dataset.row), form=btn.closest('form');
  boxes.forEach(b=>{b.checked=b.value===String(row.id);});
  if(all) all.checked=false;
  form.elements.price.value=row.price||'';
  form.elements.route_minimum.value=row.route_minimum||'';
  form.elements.mode.value='price';
  form.scrollIntoView({block:'start',behavior:'smooth'});
 }));

 const dep=document.querySelector('select[name="departamento"]'), prov=document.querySelector('select[name="provincia"]');
 if(dep&&prov){
  const opts=Array.from(prov.options).map(o=>({value:o.value,text:o.text}));
  const refresh=()=>{
   const old=prov.value, department=Object.values(geo).find(d=>d.name===dep.value);
   const names=department?Object.values(department.provinces).map(p=>p.name):null;
   prov.replaceChildren();
   opts.filter(o=>!o.value||!names||names.includes(o.value)).forEach(o=>prov.add(new Option(o.text,o.value)));
   prov.value=old;
   if(prov.selectedIndex<0) prov.selectedIndex=0;
  };
  dep.addEventListener('change',refresh); refresh();
 }

 const carrier=document.getElementById('rn-coverage-carrier');
 const route=document.getElementById('rn-coverage-route');
 const ubigeo=document.getElementById('rn-coverage-ubigeo');
 if(carrier&&route&&ubigeo){
  const routes=Array.from(route.options).map(o=>({value:o.value,text:o.text,carrier:o.dataset.carrier||'',department:o.dataset.department||''}));
  const refreshDistricts=()=>{
   ubigeo.replaceChildren(new Option('Seleccione distrito',''));
   const selected=route.selectedOptions[0], province=selected?selected.value:'', department=selected?selected.dataset.department:'';
   const districts=geo[department]&&geo[department].provinces[province]?geo[department].provinces[province].districts:{};
   Object.keys(districts).forEach(code=>ubigeo.add(new Option(districts[code]+' ('+code+')',code)));
  };
  const refreshRoutes=()=>{
   route.replaceChildren(new Option('Seleccione provincia',''));
   routes.filter(o=>o.value&&o.carrier===carrier.value).forEach(o=>{
    const option=new Option(o.text,o.value); option.dataset.carrier=o.carrier; option.dataset.department=o.department; route.add(option);
   });
   refreshDistricts();
  };
  carrier.addEventListener('change',refreshRoutes);
  route.addEventListener('change',refreshDistricts);
  refreshRoutes();
 }
});
