/* V16 HR group switcher: keeps department navigation horizontal and requires no server changes. */
(() => {
  'use strict';
  const shell=document.getElementById('kpHrNavigation');
  if (!shell) return;
  const tabs=Array.from(shell.querySelectorAll('[data-hr-group]'));
  const panels=Array.from(shell.querySelectorAll('[data-hr-links]'));
  const activate=(key, focus=false) => {
    if (!tabs.some(tab=>tab.dataset.hrGroup===key)) return;
    tabs.forEach(tab=>{
      const active=tab.dataset.hrGroup===key;
      tab.setAttribute('aria-selected',String(active));
      tab.tabIndex=active?0:-1;
      if (focus && active) tab.focus();
    });
    panels.forEach(panel=>{ panel.hidden=(panel.dataset.hrLinks!==key); });
  };
  const initial=shell.dataset.defaultGroup;
  activate(tabs.some(t=>t.dataset.hrGroup===initial)?initial:tabs[0]?.dataset.hrGroup);
  tabs.forEach((tab,index)=>{
    tab.addEventListener('click',()=>activate(tab.dataset.hrGroup));
    tab.addEventListener('keydown',event=>{
      if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
      event.preventDefault();
      const rtl=document.documentElement.dir==='rtl';
      const delta=event.key==='ArrowRight'?(rtl?-1:1):(rtl?1:-1);
      const next=event.key==='Home'?0:event.key==='End'?tabs.length-1:(index+delta+tabs.length)%tabs.length;
      activate(tabs[next].dataset.hrGroup,true);
    });
  });
})();
