(function(){'use strict';
const body=document.body, sidebar=document.getElementById('studioSidebar'), shade=document.getElementById('studioShade');
const open=()=>{sidebar?.classList.add('open');shade?.classList.add('visible');body.classList.add('studio-mobile-open')}, close=()=>{sidebar?.classList.remove('open');shade?.classList.remove('visible');body.classList.remove('studio-mobile-open')};
document.querySelectorAll('[data-sidebar-toggle]').forEach(b=>b.addEventListener('click',()=>sidebar?.classList.contains('open')?close():open()));
document.querySelectorAll('[data-sidebar-close]').forEach(b=>b.addEventListener('click',close));
document.addEventListener('keydown',e=>{if(e.key==='Escape')close()});
window.addEventListener('resize',()=>{if(window.innerWidth>1024)close()});
})();
