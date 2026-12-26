/* Blogium Performans | no external JS libraries, no tracking or network requests */
(()=>{'use strict';
 const raw=document.getElementById('perfData');if(!raw)return;
 let data;try{data=JSON.parse(raw.textContent)}catch(e){return}
 const num=n=>new Intl.NumberFormat('tr-TR').format(Number(n)||0);
 const pct=n=>new Intl.NumberFormat('tr-TR',{maximumFractionDigits:1,minimumFractionDigits:1}).format(n)+'%';
 const el=(tag,className,text)=>{const node=document.createElement(tag);if(className)node.className=className;if(text!==undefined)node.textContent=text;return node};
 const tooltipText=(label,count)=>label+' • '+num(count)+' olay';
 const series=data.series||[];
 const chartNames={visits:'Sayfa gösterimi',signups:'Yeni hesap',posts:'Yazı',comments:'Yorum',likes:'Beğeni',saves:'Kaydetme'};
 let measure='visits',style='line';
 const plot=document.getElementById('perfTrend'),select=document.getElementById('perfMeasure');
 const ns='http://www.w3.org/2000/svg';
 function svg(tag,attrs={}){const element=document.createElementNS(ns,tag);Object.entries(attrs).forEach(([k,v])=>element.setAttribute(k,String(v)));return element}
 function trend(){
  if(!plot)return;plot.replaceChildren();
  const rows=series.map(x=>({label:x.label,value:Number(x[measure])||0})), values=rows.map(x=>x.value), n=rows.length;
  if(!n){plot.append(el('p','perf-empty','Bu dönem için veri bulunamadı.'));return}
  const w=900,h=310, left=48,right=18,top=36,bottom=34,iw=w-left-right,ih=h-top-bottom;
  const max=Math.max(1,...values), y=v=>top+ih-(v/max)*ih;
  const sx=i=>left+(n===1?iw/2:i*iw/(n-1));
  const svgEl=svg('svg',{viewBox:`0 0 ${w} ${h}`,preserveAspectRatio:'none',role:'img','aria-label':chartNames[measure]+' gelişim grafiği'});
  for(let i=0;i<=4;i++){
    const gy=top+i*ih/4;svgEl.append(svg('line',{x1:left,y1:gy,x2:w-right,y2:gy}));
    const t=svg('text',{x:left-10,y:gy+4,'text-anchor':'end'});t.textContent=num(Math.round(max*(1-i/4)));svgEl.append(t)
  }
  const marks=[0,Math.max(0,Math.round((n-1)*.25)),Math.max(0,Math.round((n-1)*.5)),Math.max(0,Math.round((n-1)*.75)),n-1];
  [...new Set(marks)].forEach(i=>{const t=svg('text',{x:sx(i),y:h-5,'text-anchor':'middle'});t.textContent=rows[i].label;svgEl.append(t)});
  let points=rows.map((r,i)=>[sx(i),y(r.value)]);
  let tip=el('div','trend-tip');tip.hidden=true;plot.append(tip);
  function hoverAt(i,target){
    const bound=plot.getBoundingClientRect(),pos=(points[i][0]/w)*bound.width;
    tip.replaceChildren(el('strong','',rows[i].label),el('span','',num(rows[i].value)+' '+chartNames[measure].toLocaleLowerCase('tr-TR')));
    tip.style.left=Math.max(45,Math.min(bound.width-45,pos))+'px';
    tip.style.top=Math.max(40,points[i][1]/h*bound.height)+'px';tip.hidden=false;
  }
  if(style==='line'){
    let path=points.map((p,i)=>(i===0?'M':'L')+p[0].toFixed(2)+','+p[1].toFixed(2)).join(' ');
    const defs=svg('defs'),gradient=svg('linearGradient',{id:'perfAreaFill',x1:'0',x2:'0',y1:'0',y2:'1'});
    gradient.append(svg('stop',{offset:'0%','stop-color':'#8166ef','stop-opacity':'.30'}),svg('stop',{offset:'100%','stop-color':'#8166ef','stop-opacity':'.02'}));defs.append(gradient);svgEl.append(defs);
    svgEl.append(svg('path',{d:path+' L'+points[n-1][0]+','+(top+ih)+' L'+points[0][0]+','+(top+ih)+' Z',fill:'url(#perfAreaFill)'}));
    svgEl.append(svg('path',{d:path,class:'trend-line'}));
    points.forEach((p,i)=>{const hit=svg('circle',{cx:p[0],cy:p[1],r:Math.max(12,iw/n*.42),class:'trend-hit',tabindex:'0','aria-label':tooltipText(rows[i].label,rows[i].value)});hit.addEventListener('mouseenter',()=>hoverAt(i,hit));hit.addEventListener('focus',()=>hoverAt(i,hit));hit.addEventListener('mouseleave',()=>tip.hidden=true);hit.addEventListener('blur',()=>tip.hidden=true);svgEl.append(hit)})
  } else {
    const bw=Math.min(32,Math.max(2.5,(iw/n)*.74));
    points.forEach((p,i)=>{const hh=Math.max(2,top+ih-p[1]);const bar=svg('rect',{x:p[0]-bw/2,y:p[1],width:bw,height:hh,rx:Math.min(4,bw/4),class:'trend-bar',tabindex:'0','aria-label':tooltipText(rows[i].label,rows[i].value)});bar.addEventListener('mouseenter',()=>hoverAt(i,bar));bar.addEventListener('focus',()=>hoverAt(i,bar));bar.addEventListener('mouseleave',()=>tip.hidden=true);bar.addEventListener('blur',()=>tip.hidden=true);svgEl.append(bar)})
  }
  plot.prepend(svgEl)
 }
 select?.addEventListener('change',()=>{measure=select.value;document.getElementById('perfLegendLabel').textContent=chartNames[measure];document.getElementById('perfChartLabel').textContent=chartNames[measure]+(measure==='visits'?'':' kayıtları');trend()});
 const btnLine=document.getElementById('perfLine'),btnBars=document.getElementById('perfBars');
 [btnLine,btnBars].forEach((button,i)=>button?.addEventListener('click',()=>{style=i===0?'line':'bar';[btnLine,btnBars].forEach((b,j)=>{b?.classList.toggle('selected',i===j);b?.setAttribute('aria-pressed',i===j?'true':'false')});trend()}));
 trend();
 const colors=['#7655e7','#a998f0','#4e9edb','#34b9a0','#edaf74','#e986a4','#abb2bf'];
 const distribution=(data.pageTypes||[]).map(item=>({name:item.label,value:Number(item.total)||0}));
 const total=distribution.reduce((sum,item)=>sum+item.value,0);
 const donut=document.getElementById('perfDonut'),legend=document.getElementById('perfDonutLegend');
 if(donut && legend){legend.replaceChildren();if(total){let acc=0,stops=[];distribution.forEach((item,i)=>{const start=acc/total*100;acc+=item.value;const end=acc/total*100;stops.push(`${colors[i%colors.length]} ${start}% ${end}%`);const row=el('div','perf-donut-item');const dot=el('i');dot.style.background=colors[i%colors.length];row.append(dot,el('span','',item.name),el('strong','',pct(item.value/total*100)));legend.append(row)});donut.style.background=`conic-gradient(${stops.join(',')})`;donut.title=distribution.map(d=>`${d.name}: ${num(d.value)}`).join(' / ')}else{donut.style.background='#f1effb';legend.append(el('p','perf-empty','Bu dönemde toplu gösterim yok.'))}}
 const hourly=document.getElementById('perfHourly');if(hourly){const max=Math.max(1,...data.hourly);data.hourly.forEach((count,i)=>{const col=el('div','perf-hour-col');const bar=el('i');bar.style.height=Math.max(2,Number(count)/max*100)+'%';col.append(bar);if(i%4===0)col.append(el('small','',String(i).padStart(2,'0')));col.title=String(i).padStart(2,'0')+':00–'+String(i).padStart(2,'0')+':59 • '+num(count)+' gösterim';hourly.append(col)})}
 const peaks=document.getElementById('perfPeakHours');if(peaks){(data.peakHours||[]).forEach((h,i)=>{const span=el('span','perf-peak-pill');span.append(el('strong','',String(h.hour).padStart(2,'0')+':00'),document.createTextNode(' · '+num(h.count)+' gösterim'));peaks.append(span)})}
 const eng=document.getElementById('perfEngagement');if(eng){const keys=[['comments','Yorumlar',''],['likes','Beğeniler','rose'],['saves','Kaydetmeler','blue']];const max=Math.max(1,...keys.map(([k])=>Number(data.metrics?.[k]?.value)||0));keys.forEach(([key,label,color])=>{const val=data.metrics?.[key]?.value;const wrap=el('div');const row=el('div','perf-engage-title');row.append(el('span','',label),el('strong','',val===null?'—':num(val)));const track=el('div','perf-engage-track');const bar=el('span',color);bar.style.width=(val===null?0:Number(val)/max*100)+'%';track.append(bar);wrap.append(row,track);eng.append(wrap)})}
 const heat=document.getElementById('perfHeatmap');if(heat){const names=['Pzt','Sal','Çar','Per','Cum','Cmt','Paz'];const flat=data.heatmap.flat().map(Number),max=Math.max(1,...flat);heat.append(el('div'));for(let hour=0;hour<24;hour++)heat.append(el('span','perf-heat-hour',hour%3===0?String(hour).padStart(2,'0'):''));names.forEach((name,day)=>{heat.append(el('div','perf-heat-label',name));for(let hour=0;hour<24;hour++){const count=Number(data.heatmap[day]?.[hour])||0;const cell=el('div','perf-heat-cell');const level=count===0?0:Math.min(4,Math.max(1,Math.ceil(count/max*4)));cell.dataset.level=level;cell.title=name+' '+String(hour).padStart(2,'0')+':00 · '+num(count)+' gösterim';cell.setAttribute('aria-label',cell.title);heat.append(cell)}})}
})();
