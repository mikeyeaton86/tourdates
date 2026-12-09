const topo=require('topojson-client');const fs=require('fs');
const W=2000;
const merc=lat=>Math.log(Math.tan(Math.PI/4+lat*Math.PI/360));
const ymax=merc(83),ymin=merc(-58);
const H=Math.round(W*(ymax-ymin)/(2*Math.PI));
const P=([lng,lat])=>{lat=Math.max(-58,Math.min(83,lat));return [((lng+180)/360*W),((ymax-merc(lat))/(ymax-ymin)*H)];};
function ringPath(pts){let last=null,s='';pts.forEach(([x,y])=>{const X=Math.round(x*2)/2,Y=Math.round(y*2)/2;if(last&&last[0]===X&&last[1]===Y)return;s+=(s?'L':'M')+X+' '+Y;last=[X,Y];});return s.split('L').length>2?s+'Z':'';}
// Rings that cross the date line are unwrapped so they stay in one piece, then drawn again one world-width over.
function pathOf(geom){let d='';const polys=geom.type==='Polygon'?[geom.coordinates]:geom.type==='MultiPolygon'?geom.coordinates:[];
 for(const poly of polys)for(const ring of poly){const pts=[];let off=0,px=null;
  for(const c of ring){let [x,y]=P(c);if(px!==null){const dx=x+off-px;if(dx>W/2)off-=W;else if(dx<-W/2)off+=W;}x+=off;pts.push([x,y]);px=x;}
  const minX=Math.min(...pts.map(p=>p[0])),maxX=Math.max(...pts.map(p=>p[0]));
  d+=ringPath(pts);if(maxX>W)d+=ringPath(pts.map(([x,y])=>[x-W,y]));if(minX<0)d+=ringPath(pts.map(([x,y])=>[x+W,y]));}
 return d;}
for(const res of ['50m','110m']){
const t=JSON.parse(fs.readFileSync('node_modules/world-atlas/countries-'+res+'.json'));
const land=topo.merge(t,t.objects.countries.geometries.filter(g=>g.id!=='010'));
const borders=topo.mesh(t,t.objects.countries,(a,b)=>a!==b);
let bd='';for(const line of borders.coordinates){let s='';line.forEach(c=>{const [x,y]=P(c);s+=(s?'L':'M')+(Math.round(x*2)/2)+' '+(Math.round(y*2)/2)});bd+=s;}
const out={w:W,h:H,land:pathOf(land),borders:bd};
fs.writeFileSync('/tmp/wa/world-'+res+'.json',JSON.stringify(out));console.log(res,H,JSON.stringify(out).length);}
