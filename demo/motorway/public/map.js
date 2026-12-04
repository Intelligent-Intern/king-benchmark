import {Schema} from './iibin.js';
const $=id=>document.getElementById(id);
const canvas=$('map'), ctx=canvas.getContext('2d');
const bg=document.createElement('canvas'), b=bg.getContext('2d');
const schema=new Schema({vehicles:{id:1,type:'bytes'},stats:{id:2,type:'string'},seq:{id:3,type:'uint32'}});
let W=1000,H=500,bounds=[],state=null,cars=[],previous=new Map(),received=0;
let ws,retry,paused=false,post=2,dirty=false,seenControls=false,pending=false;
let countMode='density';
let bytes=0,bytesAt=0,bandwidth=0;
const laneNames=['LEFT','MIDDLE','RIGHT'];
const STATIONS=[300,1900,3350],names=['A','B','C'];
function road(x) {
 const t=x/4000;
 return [.025+.95*t,.59-.11*Math.sin(t*7.7)-.065*Math.cos(t*3.1)];
}
function point(x,lane=1) {
 const [a,d]=road(x), [an,dn]=road(x+1);
 const angle=Math.atan2((dn-d)*H,(an-a)*W), offset=(lane-1)*7;
 return [a*W-Math.sin(angle)*offset,d*H+Math.cos(angle)*offset,angle];
}
function ramp(x){
 const t=Math.max(0,Math.min(1,(x-1390)/400)),[sx,sy,sa]=point(1390,2);
 return [sx+t*W*.17,sy+Math.sin(t*Math.PI/2)*H*.22+t*H*.045,Math.atan2(H*(.22*Math.PI/2*Math.cos(t*Math.PI/2)+.045),W*.17)];
}
function path(g,fn,a,z,col,width,dashes=[]){
 g.beginPath();for(let x=a;x<=z;x+=5){const [xx,yy]=fn(x);if(x===a)g.moveTo(xx,yy);else g.lineTo(xx,yy);}
 g.strokeStyle=col;g.lineWidth=width;g.setLineDash(dashes);g.stroke();g.setLineDash([]);
}
function label(g,x,y,text,fg='#edf4da',fill='#243e3c'){
 g.font='600 12px monospace';const w=g.measureText(text).width+14;
 x=Math.max(3,Math.min(W-w-3,x-w/2));y=Math.max(3,Math.min(H-23,y));
 g.fillStyle=fill;g.fillRect(x,y,w,21);g.fillStyle=fg;g.textAlign='left';g.fillText(text,x+7,y+15);return [x,y,w,21];
}
function background(){
 let seed=8141;const rand=()=>((seed=(seed*1664525+1013904223)>>>0)/4294967296);
 b.fillStyle='#ced3b9';b.fillRect(0,0,W,H);
 const fields=['#c2cba8','#d0ca9e','#b3c2a5','#cad2b6','#c9bc90','#b8c395'];
 // Patchwork follows the shape of the landscape. A separate layer keeps it off the wire.
 b.save();b.translate(-50,-45);b.rotate(-.08);
 for(let y=-60;y<H+160;y+=70)for(let x=-80;x<W+260;x+=118){
   b.fillStyle=fields[Math.floor(rand()*fields.length)];b.fillRect(x+2,y+2,114,66);
   b.strokeStyle='#65795a24';b.lineWidth=.8;
   for(let j=7;j<65;j+=6){b.beginPath();b.moveTo(x+4,y+j);b.lineTo(x+113,y+j);b.stroke();}
 }
 b.restore();
 for(const [cx,cy,r] of [[.06,.24,.14],[.46,.17,.13],[.93,.36,.15],[.66,.94,.13]]){
   for(let i=0;i<180;i++){
     const a=rand()*6.28,rad=Math.sqrt(rand())*r;
     const x=(cx+Math.cos(a)*rad)*W,y=(cy+Math.sin(a)*rad)*H;
     b.beginPath();b.arc(x+1,y+1,3+rand()*5,0,Math.PI*2);b.fillStyle=['#7b9776','#90a27e','#849974','#749175'][i%4];b.fill();
   }
 }
 const water=x=>[W*x/4000,H*(.14+.09*Math.sin(x/610)+.18*(x/4000))];
 path(b,water,0,4000,'#a4baac',16);path(b,water,0,4000,'#88b4b2',11);
 for(let x=80;x<W;x+=173) {
   b.save();b.translate(x, Math.floor(rand()*H*.19)+H*.7);b.rotate(-.18);
   for(let i=0;i<4;i++){b.fillStyle='#879487';b.fillRect(i*9,0,7,13);b.fillStyle='#d9d4c2';b.fillRect(i*9,-1,6,11);}b.restore();
 }
 path(b,ramp,1390,1790,'#a6ab95',16);path(b,ramp,1390,1790,'#59615d',12);path(b,ramp,1390,1790,'#e0d6aa',1,[7,7]);
 path(b,x=>point(x),0,4000,'#959e8e',33);path(b,x=>point(x),0,4000,'#e8e3cc',28);
 path(b,x=>point(x),0,4000,'#4e5858',25);
 for(const l of [.5,1.5])path(b,x=>point(x,l),0,4000,'#c7c9bc',1,[6,6]);
 for(const x of [0,1000,2000,3000,4000]){
   const [px,py]=point(x,0);b.fillStyle='#36483d';b.font='600 11px monospace';b.textAlign='center';b.fillText('km '+x/1000,Math.min(W-24,Math.max(24,px)),py-25);
 }
 const [rx,ry]=ramp(1785);label(b,rx,ry+8,'EXIT 14 ↗');
}
function resize(){
 const r=canvas.getBoundingClientRect(),dpr=Math.min(devicePixelRatio||1,2);
 W=Math.max(650,Math.round(r.width));H=W*r.height/r.width;
 canvas.width=r.width*dpr;canvas.height=r.height*dpr;
 bg.width=W*dpr;bg.height=H*dpr;b.setTransform(dpr,0,0,dpr,0,0);
 ctx.setTransform(canvas.width/W,0,0,canvas.height/H,0,0);background();draw();
}
function draw(){
 ctx.drawImage(bg,0,0,W,H);
 if(!state)return;
 const t=Math.min(1,(performance.now()-received)/200);
 if(state.queue && state.settings.sensors){
   path(ctx,x=>point(x,3.8),3400-state.queue,3400,'#d67539',4);
   const [mx,my]=point(3400-state.queue,4);label(ctx,mx,my+10,(state.queue/1000).toFixed(2)+' km queue','#fff8e6','#9d4b28');
 }
 if(state.diversion)path(ctx,ramp,1390,1790,'#f8cb4f',3,[7,3]);
 if(state.settings.closedLane>=0){
   const [xx,yy,ang]=point(3400,state.settings.closedLane);
   ctx.save();ctx.translate(xx,yy);ctx.rotate(ang);ctx.fillStyle='#f8b13d';ctx.fillRect(-6,-4,12,8);ctx.fillStyle='#572b19';ctx.fillRect(-1,-4,3,8);ctx.restore();
   label(ctx,xx,yy+40,laneNames[state.settings.closedLane]+' CLOSED','#fff4d5','#813c23');
 }
 for(const v of cars){
   const old=previous.get(v.id);
   const x=old?old.x+(v.x-old.x)*t:v.x;
   const lane=old && old.lane<3 && v.lane<3 ? old.lane+(v.lane-old.lane)*t : v.lane;
   const [px,py,angle]=v.lane===3?ramp(x):point(x,lane);
   ctx.save();ctx.translate(px,py);ctx.rotate(angle);
   ctx.fillStyle='#182a2c';ctx.fillRect(-2.8,-1.9,5.6,3.8);
   ctx.fillStyle=v.lane===3?'#ffe16b':v.v<30?'#ff9b61':'#a3ebcd';ctx.fillRect(-2.3,-1.4,4.6,2.8);
   ctx.restore();
 }
 bounds=[];
 STATIONS.forEach((s,i)=>{
   const [x,y,angle]=point(s);
   ctx.save();ctx.translate(x,y);ctx.rotate(angle);
   const pulse=state.settings.sensors && cars.some(v=>v.lane<3 && Math.abs(v.x-s)<6);
   ctx.strokeStyle=pulse?'#fff38b':'#d5e0c47f';ctx.lineWidth=1.3;
   for(let lane=0;lane<3;lane++)ctx.strokeRect(-3,(lane-1)*7-2.8,6,5.6);
   ctx.restore();ctx.beginPath();ctx.moveTo(x,y-13);ctx.lineTo(x,y-41);ctx.strokeStyle='#385950';ctx.stroke();
   bounds.push(label(ctx,x,y-60,'LOOP '+names[i],post===i?'#13352c':'#f1f3de',post===i?'#d9edab':'#3e5a4f'));
 });
 for(const [x,n,warn] of [[800,1,state.diversion],[1200,2,state.queue>0 && state.settings.sensors]]){
   const [px,py]=point(x);
   ctx.fillStyle='#344644';ctx.fillRect(px-1.5,py-15,3,30);
   label(ctx,px,py-39,warn?(n===1?'EXIT 14 ↗':'QUEUE !'):'G0'+n,warn?'#ffce5c':'#cbd6c6','#293934');
 }
}
canvas.addEventListener('click',e=>{const r=canvas.getBoundingClientRect(),x=(e.clientX-r.left)*W/r.width,y=(e.clientY-r.top)*H/r.height;
 bounds.forEach(([a,b,w,h],i)=>{if(x>=a && x<=a+w && y>=b && y<=b+h)select(i);});});
function select(i){post=i;document.querySelectorAll('[data-post]').forEach((btn,k)=>btn.setAttribute('aria-pressed',String(k===i)));if(state)update();draw();}
document.querySelectorAll('[data-post]').forEach(btn=>btn.onclick=()=>select(Number(btn.dataset.post)));
function update(){
 const s=state;const online=s.settings.sensors;
 $('active').textContent=s.active;
 $('fleetTarget').textContent=s.settings.mode==='count'?'Target: '+s.settings.target:'Density target: '+s.settings.density+' /km/lane';
 if($('volumeMode'))$('volumeMode').textContent=s.settings.mode==='count'?'Holding '+s.settings.target+' vehicles':'Density controls arrivals';
 $('densityValue').textContent=s.density+' /km/lane';
 $('queue').textContent=online?(s.queue/1000).toFixed(2)+' km':'Unknown';$('diverted').textContent=s.diverted;
 $('pace').textContent=s.settings.rate+'× speed';
 document.querySelectorAll('[data-lane]').forEach(b=>b.setAttribute('aria-pressed',String(+b.dataset.lane===s.settings.closedLane)));
 $('clock').textContent=[Math.floor(s.time/3600),Math.floor(s.time/60)%60,s.time%60].map(x=>String(x).padStart(2,'0')).join(':');
 $('diversion').textContent=s.diversion?(s.clearing?'Clearing · diversion active':'Diversion active'):'Normal routing';$('diversion').classList.toggle('warn',s.diversion);
 $('reason').textContent=!online?'Detector feed offline. Last routing decision retained.':s.clearing?'Queue below 1.00 km for '+s.clearing+' of 60 seconds. Diversion remains active.':s.diversion?'Traffic is directed off the motorway. Diversion clears after 60 s below 1.00 km.':'Automatic diversion starts at 1.50 km of continuous queue.';
 $('sign1').textContent=s.diversion?'QUEUE AHEAD · TAKE EXIT 14':'ROUTE OPEN';
 $('sign2').textContent=!online?'DETECTORS OFFLINE':s.queue?'SLOW TRAFFIC · QUEUE AHEAD':s.settings.closedLane>=0?laneNames[s.settings.closedLane]+' LANE CLOSED':'ROAD CLEAR';
 $('sensorTitle').textContent='Loop '+names[post]+' · km '+(STATIONS[post]/1000).toFixed(2)+(online?'':' · offline');
 const det=s.sensors[post];$('mean').textContent=online && det.speed!==null?det.speed+' km/h':'—';
 $('occ').textContent=online?det.occupancy+'%':'—';$('flow').textContent=online?det.flow+' veh/min':'—';
 $('wire').textContent=s.viewers+' watching · '+(bandwidth/1024).toFixed(1)+' KiB/s received';
 if($('controls') && !dirty && !pending) {for(const [k,v] of Object.entries(s.settings)){
   if(k==='mode'){countMode=v;continue;}
   const input=$(k);if(!input)continue;if(k==='target' && s.settings.mode==='density'){input.value=Math.max(1,Math.min(900,s.active));continue;}if(input.type==='checkbox')input.checked=v;else input.value=v;
 } outputs();seenControls=true;}
}
function outputs(){$('speedOut').textContent=$('speed').value+' km/h';$('densityOut').textContent=$('density').value;}
if($('controls')){
 $('controls').oninput=e=>{dirty=true;if(e.target.id==='density')countMode='density';if(e.target.id==='target')countMode='count';outputs();};
 function setCount(change=0){
   if(change) $('target').value=Math.min(900,Math.max(1,(Number($('target').value)||state.active)+change));
   if(!$('target').reportValidity())return;
   countMode='count';dirty=true;save({mode:'count',target:Number($('target').value)});
 }
 $('fewer').onclick=()=>setCount(-25);$('more').onclick=()=>setCount(25);$('setCount').onclick=()=>setCount();

 async function save(values){
   if(pending || !seenControls)return;
   pending=true;
   try{const res=await fetch('/controls',{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('[name=csrf-token]').content},body:JSON.stringify(values)});
     if(!res.ok)throw Error();dirty=false;$('feedback').textContent='Settings saved.';
   }catch{$('feedback').textContent='Settings could not be saved. Reload the control desk and try again.';}
   finally{pending=false;}
 }
 document.querySelectorAll('[data-lane]').forEach(b=>b.onclick=()=>save({closedLane:+b.dataset.lane}));
 $('controls').onsubmit=e=>{e.preventDefault();save({mode:countMode,target:+$('target').value,density:+$('density').value,speed:+$('speed').value,rate:+$('rate').value,sensors:$('sensors').checked});};
 $('rush').onclick=()=>save({mode:'density',density:65,speed:110,rate:32,closedLane:2,sensors:true});
}
function status(text,ok=false){$('status').textContent=text;$('status').classList.toggle('on',ok);}
function connect(){
 const sock=ws=new WebSocket('wss://'+location.host+'/stream');sock.binaryType='arraybuffer';
 sock.onmessage=e=>{
   if(sock!==ws || paused)return;
   const msg=schema.decode(new Uint8Array(e.data)), data=new DataView(msg.vehicles.buffer,msg.vehicles.byteOffset,msg.vehicles.byteLength);
   previous=new Map(cars.map(v=>[v.id,v]));cars=[];
   for(let i=0;i<data.byteLength;i+=8)cars.push({id:data.getUint32(i),x:data.getUint16(i+4)/10,lane:data.getUint8(i+6),v:data.getUint8(i+7)});
   state=JSON.parse(msg.stats);received=performance.now();bytes+=e.data.byteLength;
   if(!bytesAt)bytesAt=received;if(received-bytesAt>=1000){bandwidth=bytes*1000/(received-bytesAt);bytes=0;bytesAt=received;}
   document.body.dataset.seq=msg.seq;status('Live stream',true);update();
 };
 sock.onclose=()=>{if(sock!==ws||paused)return;status('Reconnecting…');retry=setTimeout(connect,900);};
}
$('pause').onclick=()=>{paused=!paused;clearTimeout(retry);if(paused){ws?.close();status('View paused');}else{cars=[];bytesAt=0;bytes=0;connect();}$('pause').textContent=paused?'Resume live':'Pause view';};
new ResizeObserver(resize).observe(canvas);select(2);connect();
function animate(){if(!paused && performance.now()-received<270 && state)draw();requestAnimationFrame(animate);}animate();
