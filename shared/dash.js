/* shared/dash.js – panely Áčko a Extra touch (na výšku, 1080×1920).
   Pořadí a obsah bloků se načítá z administrace (screens/api.php?op=panel), při výpadku se použije poslední uložená kopie / výchozí bloky. */
(function(){
  var MODE=window.DASH_MODE||'acko',KEY=MODE==='touch'?'extratouch':'acko';
  var EDIT=/[?&]edit=1/.test(location.search);          // náhled v administraci: bez automatiky, bez dotazování serveru
  var API='/screens/api.php',LAT=49.1913,LON=16.5849,IDLE=30000;
  var PT=window.PANEL_TYPES;
  var WX={0:['fa-sun','Jasno'],1:['fa-cloud-sun','Převážně jasno'],2:['fa-cloud-sun','Polojasno'],3:['fa-cloud','Zataženo'],45:['fa-smog','Mlha'],48:['fa-smog','Mlha'],
    51:['fa-cloud-rain','Mrholení'],53:['fa-cloud-rain','Mrholení'],55:['fa-cloud-rain','Mrholení'],61:['fa-cloud-showers-heavy','Déšť'],63:['fa-cloud-showers-heavy','Déšť'],65:['fa-cloud-showers-heavy','Silný déšť'],
    71:['fa-snowflake','Sněžení'],73:['fa-snowflake','Sněžení'],75:['fa-snowflake','Silné sněžení'],80:['fa-cloud-showers-heavy','Přeháňky'],81:['fa-cloud-showers-heavy','Přeháňky'],82:['fa-cloud-showers-heavy','Silné přeháňky'],95:['fa-bolt','Bouřka'],96:['fa-bolt','Bouřka'],99:['fa-bolt','Bouřka']};
  var wx=function(c){return WX[c]||['fa-cloud','Oblačno'];};
  var $=function(s,r){return (r||document).querySelector(s);};
  var DAYS=['Ne','Po','Út','St','Čt','Pá','So'];
  var esc=function(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});};

  /* ---------- obsah bloků ---------- */
  function ct(i,l,v){return '<div class="ct"><i class="fas '+i+'"></i><div><small>'+l+'</small><b>'+v+'</b></div></div>';}
  var R={
    welcome:function(b){return '<div class="hero"><span class="kick"><i class="fas fa-graduation-cap"></i>&nbsp; '+esc(b.kick||'Čichnova 23, Brno')+'</span><h1>'+esc(b.t1||'Vítejte na')+' <em>'+esc(b.t2||'Čichnově')+'</em></h1><p>'+esc(b.sub||'Střední škola a vyšší odborná škola informatiky a financí Brno')+'</p></div>';},
    weather:function(b){return '<h2>'+esc(b.title||'Počasí')+' <em>'+esc(b.em||'v Brně')+'</em></h2><div class="sub">'+esc(b.sub||'Aktuální stav a výhled na další dny')+'</div><div id="wxbody"></div>';},
    contact:function(b){
      var rows=String(b.items!=null?b.items:window.PANEL_CONTACT).split('\n').filter(function(r){return r.trim();}).slice(0,6),I=window.PANEL_ICONS;
      return '<h2>'+esc(b.title||'Jak nás')+' <em>'+esc(b.em||'zastihnete')+'</em></h2><div class="sub">'+esc(b.sub||'Rádi vám pomůžeme')+'</div><div class="cts">'
        +rows.map(function(r,i){var k=r.indexOf('|'),l=k<0?'':r.slice(0,k).trim(),v=k<0?r.trim():r.slice(k+1).trim();return ct(I[Math.min(i,I.length-1)],esc(l),esc(v));}).join('')+'</div>';},
    text:function(b){return '<div class="txt"><h2>'+esc(b.title||b.name||'')+'</h2><div class="body">'+esc(b.body||'')+'</div></div>';},
    empty:function(){return '<div class="hero"><h1>Žádný <em>aktivní blok</em></h1><p>Zapněte alespoň jeden blok v administraci → Panely.</p></div>';}
  };
  function frame(c){
    var f=c.frame||{},lg=$('.logo img'),ft=$('.foot');
    if(lg&&(f.logo||window.PANEL_FRAME.logo)!==lg.getAttribute('src'))lg.src=f.logo||window.PANEL_FRAME.logo;
    if(ft)ft.textContent=f.foot!=null&&f.foot!==''?f.foot:window.PANEL_FRAME.foot;
  }

  /* ---------- konfigurace ---------- */
  var cfg=null,rev=-1;
  try{var raw=localStorage.getItem('dash.cfg.'+KEY);if(raw)cfg=JSON.parse(raw);}catch(e){}
  if(!cfg||!cfg.blocks)cfg=window.PANEL_DEFAULT();

  function makeSlides(c){
    var out=[];
    (c.blocks||[]).forEach(function(b){
      if(!b.on&&!EDIT)return;
      var t=PT[b.type]||PT.text,s={id:b.id,name:b.name||t.t,icon:t.ic,dur:Math.max(3,+b.dur||12),off:!b.on};
      if(b.type==='poster'){if(!b.url)return;s.img=b.url;}
      else if(b.type==='stack'){s.stack=(b.urls||[]).filter(Boolean).slice(0,2);if(!s.stack.length)return;}
      else s.html=function(){return (R[b.type]||R.text)(b);};
      out.push(s);
    });
    if(!out.length)out.push({id:'_',name:'Prázdné',icon:'fa-ban',dur:30,html:R.empty});
    return out;
  }

  var loaded=false,slides=[],stage=$('#stage'),dots=$('#dots'),cur=-1,t0=0,paused=0,idleT=null;

  function build(){
    slides=makeSlides(cfg);cur=-1;
    stage.innerHTML='';dots.innerHTML='';
    dots.className='dots'+(slides.length>14?' many':'');
    slides.forEach(function(s,i){
      var el=document.createElement('section');el.className='slide'+(s.img?' img':'')+(s.stack?' img stack':'');
      if(s.stack){
        el.innerHTML=s.stack.map(function(u){return '<div class="pane"><div class="blur" style="background-image:url(\''+esc(u)+'\')"></div><img alt="'+esc(s.name)+'" src="'+esc(u)+'"></div>';}).join('');
      }else if(s.img){
        el.innerHTML='<div class="blur" style="background-image:url(\''+esc(s.img)+'\')"></div><img alt="'+esc(s.name)+'" src="'+esc(s.img)+'">';
        $('img',el).onerror=function(){var keep=cur>=0?slides[cur]:null;slides=slides.filter(function(x){return x!==s;});if(!slides.length)return;rebuildDots();cur=-1;go(keep&&keep!==s?slides.indexOf(keep):0,true,1);el.remove();};
      }else el.innerHTML=s.html();
      stage.appendChild(el);s.el=el;
    });
    rebuildDots();
  }
  function rebuildDots(){
    dots.innerHTML='';
    slides.forEach(function(s,i){var d=document.createElement('i');d.title=s.name;d.innerHTML='<b></b>';d.onclick=function(){go(i,false,i>cur?1:-1);hold();};dots.appendChild(d);});
  }
  function go(i,force,dir){
    var n=slides.length;if(!n)return;
    var raw=i,d=dir||(raw<cur?-1:1);i=((i%n)+n)%n;
    if(i===cur&&!force)return;
    var prev=cur>=0?slides[cur]:null,nx=slides[i];
    if(prev&&prev.el&&prev!==nx){prev.el.style.setProperty('--in',(-d*7)+'%');prev.el.classList.remove('on');}
    nx.el.style.transition='none';nx.el.style.setProperty('--in',(d*7)+'%');void nx.el.offsetWidth;nx.el.style.transition='';
    nx.el.classList.add('on');
    cur=i;
    [].forEach.call(dots.children,function(x,k){x.classList.toggle('on',k===i);x.firstChild.style.width=k===i&&paused?'100%':'0';});
    var b=nx.el.querySelector('#wxbody');if(b)renderWx();
    t0=Date.now();
  }
  function tick(){
    if(EDIT||!slides.length)return;
    var s=slides[cur<0?0:cur],el=Date.now()-t0,d=dots.children[cur];
    if(d)d.firstChild.style.width=(paused?100:Math.min(100,el/(s.dur*10)))+'%';
    if(!paused&&el>=s.dur*1000)go(cur+1,false,1);
  }
  function hold(){if(EDIT)return;paused=1;clearTimeout(idleT);idleT=setTimeout(function(){paused=0;t0=Date.now();},IDLE);}
  function step(k){go(cur+k,false,k);hold();}
  $('#prev').onclick=function(){step(-1);};$('#next').onclick=function(){step(1);};

  /* přijetí nové konfigurace (ze serveru nebo z náhledu v administraci) */
  function apply(c,gotoId){
    if(!c||!c.blocks)return;
    var keep=loaded&&cur>=0&&slides[cur]?slides[cur].id:null;cfg=c;loaded=true;frame(c);build();   // první konfigurace ze serveru začíná od prvního bloku
    var want=gotoId||keep,i=0;slides.forEach(function(s,k){if(s.id===want)i=k;});
    go(i,true,1);
  }

  /* ---------- počasí ---------- */
  var W=null;
  function loadWx(){
    fetch('https://api.open-meteo.com/v1/forecast?latitude='+LAT+'&longitude='+LON+'&current=temperature_2m,weather_code,relative_humidity_2m,wind_speed_10m&daily=weather_code,temperature_2m_max,temperature_2m_min&timezone=Europe%2FPrague')
      .then(function(r){return r.json();}).then(function(d){W=d;paintWx();}).catch(function(){});
  }
  function paintWx(){
    if(!W)return;var c=W.current,w=wx(c.weather_code);
    $('#hwi').className='fas '+w[0];$('#hwt').textContent=Math.round(c.temperature_2m)+'°C';$('#hwd').textContent=w[1];
    renderWx();
  }
  function renderWx(){
    var box=$('#wxbody');if(!box||!W)return;var c=W.current,w=wx(c.weather_code),h='';
    h+='<div class="now"><i class="fas '+w[0]+'"></i><div><b>'+Math.round(c.temperature_2m)+'°</b><span>'+w[1]+'</span></div></div>';
    h+='<div class="stats"><div class="stat"><i class="fas fa-droplet"></i><div><b>'+Math.round(c.relative_humidity_2m)+' %</b><small>Vlhkost</small></div></div><div class="stat"><i class="fas fa-wind"></i><div><b>'+Math.round(c.wind_speed_10m)+' km/h</b><small>Vítr</small></div></div></div><div class="days">';
    for(var i=1;i<=4;i++){var dd=new Date(W.daily.time[i]+'T12:00'),f=wx(W.daily.weather_code[i]);
      h+='<div class="day"><small>'+DAYS[dd.getDay()]+' '+dd.getDate()+'.'+(dd.getMonth()+1)+'.</small><i class="fas '+f[0]+'"></i><b>'+Math.round(W.daily.temperature_2m_max[i])+'°</b><span>'+Math.round(W.daily.temperature_2m_min[i])+'°</span></div>';}
    box.innerHTML=h+'</div>';
  }
  function clock(){
    var d=new Date(),p=function(n){return String(n).padStart(2,'0');};
    $('#ck').textContent=p(d.getHours())+':'+p(d.getMinutes());
    $('#dt').textContent=d.toLocaleDateString('cs-CZ',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
  }

  /* ---------- dotazování serveru na změny z administrace ---------- */
  function pollCfg(){
    fetch(API+'?op=panel&p='+KEY+'&since='+rev+'&t='+Date.now(),{cache:'no-store'}).then(function(r){return r.json();}).then(function(j){
      if(typeof j.rev!=='number'||j.rev===rev)return;
      rev=j.rev;
      if(j.cfg&&j.cfg.blocks){try{localStorage.setItem('dash.cfg.'+KEY,JSON.stringify(j.cfg));}catch(e){}apply(j.cfg);}
    }).catch(function(){});
  }

  document.body.classList.add(MODE);
  frame(cfg);build();clock();go(0,true,1);loadWx();
  setInterval(clock,1000);setInterval(tick,100);setInterval(loadWx,600000);
  if(EDIT){
    document.body.classList.add('edit');
    window.addEventListener('message',function(e){
      if(e.origin!==location.origin||!e.data||e.data.t!=='dash-cfg')return;
      apply(e.data.cfg,e.data.goto);
    });
    try{parent.postMessage({t:'dash-ready'},location.origin);}catch(e){}
  }else{
    pollCfg();setInterval(pollCfg,5000);
    setTimeout(function(){location.reload();},6*3600*1000);
  }

  (function(){
    var x0=null;
    stage.addEventListener('touchstart',function(e){x0=e.touches[0].clientX;},{passive:true});
    stage.addEventListener('touchend',function(e){if(x0===null)return;var dx=e.changedTouches[0].clientX-x0;x0=null;if(Math.abs(dx)>60)step(dx<0?1:-1);},{passive:true});
    document.addEventListener('keydown',function(e){if(e.key==='ArrowRight')step(1);if(e.key==='ArrowLeft')step(-1);});
    document.addEventListener('contextmenu',function(e){e.preventDefault();});
  })();
})();
