{
const V=document.documentElement.dataset.v,H=`navrh-${V}.html`,NB=`nabor-${V}.html`;
const $=i=>document.getElementById(i),IMG='https://www.skpostrizin.cz/assets/img/',FB='https://www.facebook.com/skpostrizin',IG='https://www.instagram.com/_sk_postrizin_/';
const M={'Týmy':['Mini přípravka','Mladší přípravka B','Mladší přípravka A','Starší přípravka','Muži','Pohybovky','Nohejbal'],'Zápasy':['Kalendář','Výsledky','Tabulky'],'Pro rodiče':['Nábor dětí','Tréninky','Příspěvky','Jak funguje KIS','Parkování'],'Klub':['O klubu','Napsali o nás','Partneři','Hospůdka','Hymna klubu','Kontakt']};
const url=x=>x=='Nábor dětí'?NB:x=='Kalendář'||x=='Tréninky'?H+'#kalendar':x=='Výsledky'?H+'#vysledky':'#';
document.querySelector('header').innerHTML=`<div class="w"><a class="logo" href="${H}"><img src="${IMG}logo.jpg" alt=""><span>SK Postřižín<small>Návrh nového webu</small></span></a><nav id="nav">${Object.entries(M).map(([k,v])=>`<div class="grp"><button aria-expanded="false">${k} <i class="ti ti-chevron-down"></i></button><ul>${v.map(x=>`<li><a href="${url(x)}">${x}</a></li>`).join('')}</ul></div>`).join('')}</nav><a class="ic" href="${FB}" aria-label="Facebook klubu"><i class="ti ti-brand-facebook"></i></a><a class="ic" href="${IG}" aria-label="Instagram klubu"><i class="ti ti-brand-instagram"></i></a><a class="btn" href="${NB}">Chci hrát</a><button id="mb" aria-label="Menu" aria-expanded="false"><i class="ti ti-menu-2"></i></button></div>`;
document.querySelector('footer').innerHTML=`<div class="w"><div><h3>Sportovní klub Postřižín, spolek</h3><p>Máslovická 103, 250 70 Postřižín</p><a href="mailto:skpostrizin@seznam.cz">skpostrizin@seznam.cz</a><br><a href="tel:+420605135811">605 135 811</a></div><div><h3>Pro rodiče</h3><a href="${NB}">Nábor dětí</a><br><a href="https://clen.skpostrizin.cz/v2/sign-in">Přihlášení do KIS</a></div><div><h3>Klub</h3><a href="#">O klubu</a><br><a href="#">Hospůdka</a><br><a href="#">Hymna klubu</a></div><div><h3>Sledujte nás</h3><a href="${FB}">Facebook</a><br><a href="${IG}">Instagram</a></div></div>`;
const B=[...document.querySelectorAll('.grp>button')],shut=()=>B.forEach(b=>b.setAttribute('aria-expanded',false));
B.forEach(b=>b.onclick=e=>{e.stopPropagation();const o=b.getAttribute('aria-expanded')=='true';shut();b.setAttribute('aria-expanded',!o)});
document.onclick=shut;document.onkeydown=e=>{if(e.key=='Escape')shut()};
const nb=!!$('fm');document.body.insertAdjacentHTML('afterbegin',`<div class="vb"><div class="w">Barvy: ${['Tmavá modrá','Tmavá zelená','Modrá podle dresů','Bílá'].map((x,i)=>`<a href="${nb?'nabor':'navrh'}-${i+1}.html"${V==i+1?' aria-current="page"':''}>${i+1}. ${x}</a>`).join('')}</div></div>`);
$('mb').onclick=()=>$('mb').setAttribute('aria-expanded',$('nav').classList.toggle('on'));
$('nav').addEventListener('click',e=>{if(e.target.closest('a')){$('nav').classList.remove('on');$('mb').setAttribute('aria-expanded',false)}});
const T=[['Mini přípravka','2020 a mladší','Martin Ivan','St 17:00, Čt 17:30, Ne 15:30'],['Mladší přípravka B','2018 a 2019','Zdeněk Potůček','Út 17:00, Čt 17:00, Ne 16:30'],['Mladší přípravka A','2018 a 2019','Adam Kroupa','Út 18:00, Čt 18:30, Ne 17:00'],['Starší přípravka','2016 a 2017','Adam Kroupa','Út 18:00, Čt 18:30, Ne 17:00']];
if($('tm'))$('tm').innerHTML=T.map(t=>`<a class="card team" href="${NB}"><i class="ti ti-arrow-right ar" aria-hidden="true"></i><h3>${t[0]}</h3><b>${t[1]}</b><p class="mut">Trenér ${t[2]}</p><p class="mut">${t[3]}</p></a>`).join('');
if($('who'))$('who').innerHTML=T.map(t=>`<li><b>${t[0]}</b>, ročníky ${t[1]}<br><span class="mut">Ozve se vám trenér ${t[2]}. ${t[3]}</span></li>`).join('');
if($('tym'))$('tym').innerHTML='<option>Nevím, poraďte mi</option>'+T.map(t=>`<option>${t[0]} (${t[1]})</option>`).join('');
if($('cal')){
const m='multifunkční hřiště',h='hala ZŠ Odolena Voda',R={2:[['17:00–18:00',1,m],['18:00–19:00',2,m],['18:00–19:00',3,m]],3:[['17:00–18:00',0,m]],4:[['17:00–18:00',1,m],['17:30–18:30',0,h],['18:30–19:30',2,h],['18:30–19:30',3,h]],0:[['15:30–16:30',0,h],['16:30–17:30',1,h],['17:00–18:00',2,m],['17:00–18:00',3,m]]};
const N=['Leden','Únor'],G=['ledna','února'],W=['Neděle','Pondělí','Úterý','Středa','Čtvrtek','Pátek','Sobota'];let mo=0,day=5;
const ev=d=>{const x=new Date(2027,mo,d);if(mo==0&&d<5)return[];const f=$('ct').value;return(R[x.getDay()]||[]).filter(e=>f==''||e[1]==f)};
$('ct').innerHTML='<option value="">Všechny týmy</option>'+T.map((t,i)=>`<option value="${i}">${t[0]}</option>`).join('');
const draw=()=>{const n=new Date(2027,mo+1,0).getDate(),s=(new Date(2027,mo,1).getDay()+6)%7;if(!ev(day).length)for(day=1;day<n&&!ev(day).length;)day++;
$('mn').textContent=N[mo]+' 2027';$('pv').disabled=mo==0;$('nx').disabled=mo==1;
$('cal').innerHTML=['Po','Út','St','Čt','Pá','So','Ne'].map(x=>`<span>${x}</span>`).join('')+'<i></i>'.repeat(s)+Array.from({length:n},(_,i)=>i+1).map(d=>ev(d).length?`<button data-d="${d}" aria-pressed="${d==day}">${d}</button>`:`<i>${d}</i>`).join('');
$('cd').innerHTML=`<h3>${W[new Date(2027,mo,day).getDay()]} ${day}. ${G[mo]}</h3><ul>${ev(day).map(e=>`<li><b>${e[0]}</b><span>${T[e[1]][0]}</span><span class="mut">${e[2]}</span></li>`).join('')}</ul>`};
$('cal').onclick=e=>{const b=e.target.closest('button');if(b){day=+b.dataset.d;draw();$('cal').querySelector('[aria-pressed=true]').focus({preventScroll:true})}};
$('ct').onchange=draw;$('pv').onclick=()=>{mo=0;day=5;draw()};$('nx').onclick=()=>{mo=1;day=2;draw()};draw()}
if($('fm'))$('fm').onsubmit=e=>{e.preventDefault();const g=$('msg'),bad=t=>{g.className='e';g.textContent=t};
if(!$('jm').value.trim())return bad('Vyplňte prosím své jméno.'),$('jm').focus();
if(!$('tl').value.trim()&&!$('em').value.trim())return bad('Vyplňte prosím telefon nebo e-mail.'),$('tl').focus();
if($('em').value&&!$('em').checkValidity())return bad('Zkontrolujte prosím e-mail.'),$('em').focus();
g.className='';g.textContent='Toto je zatím návrh webu, přihláška se nikam neodeslala.'};
}
