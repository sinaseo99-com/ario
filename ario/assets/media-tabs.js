(() => {
  const stage=document.querySelector('.stage-machine'), heroVideo=document.getElementById('hero-video');
  function stop(host) {
    host.querySelector('iframe')?.remove();
    const button=host.querySelector('.watch');
    if(button)button.hidden=false;
  }
  function play(host) {
    document.querySelectorAll('.player iframe').forEach(frame=>stop(frame.parentElement));
    const frame=document.createElement('iframe');
    frame.title='معرفی دورکن Felder K945S از کانال رسمی فلدر';
    frame.allow='autoplay; encrypted-media; picture-in-picture; fullscreen';
    frame.allowFullscreen=true;
    frame.referrerPolicy='strict-origin-when-cross-origin';
    frame.src='https://www.youtube-nocookie.com/embed/sw0WGaFVCZc?autoplay=1';
    host.querySelector('.watch').hidden=true;
    host.prepend(frame);
  }
  document.querySelector('.pdp-views').addEventListener('click',event=>{
    const button=event.target.closest('button');
    if(!button)return;
    const video=button.hasAttribute('data-video');
    stage.hidden=video;heroVideo.hidden=!video;
    if(video)play(heroVideo.querySelector('.player'));else stop(heroVideo.querySelector('.player'));
  });
  document.querySelectorAll('.watch').forEach(button=>button.onclick=()=>play(button.closest('.player')));
  document.querySelectorAll('.info-panel').forEach(panel=>{
    new MutationObserver(()=>{if(panel.hidden)panel.querySelectorAll('.player').forEach(stop);}).observe(panel,{attributes:true,attributeFilter:['hidden']});
  });
  const brochure=document.querySelector('#show-pdf');
  brochure.onclick=()=>{const frame=document.createElement('iframe');frame.src=brochure.dataset.src;frame.title='کاتالوگ رسمی دورکن K945S';frame.className='catalog-frame';brochure.replaceWith(frame);};
})();
