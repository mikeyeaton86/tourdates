const {chromium}=require('playwright');
(async()=>{const b=await chromium.launch();
for(const [f,w,h,sc,out] of [['og.html',1200,630,1,'og-card.png'],['banner.html',1544,500,1,'banner-1544x500.png'],['banner.html',1544,500,.5,'banner-772x250.png']]){
 const p=await (await b.newContext({viewport:{width:w,height:h},deviceScaleFactor:sc})).newPage();
 await p.goto(''file://'+__dirname+'/'+f);await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(300);
 await p.screenshot({path:__dirname+'/'+out});}
await b.close()})();
