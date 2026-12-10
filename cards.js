/* Course cards: real photo banners (loaded over gradient fallback) + link each card to its course page */
(function(){
  var CARDS=[
    ["Occupational Certificate: Project Manager","project-management","images/course-project-management-v5.jpg","0% 50%"],
    ["Procurement Officer","procurement-officer","images/course-procurement-officer-v6.jpg","0% 50%"],
    ["AI & New Venture Creation","new-venture","images/course-ai-new-venture-v6.jpg","0% 50%"], // before NVC: the match is "title contains", first hit wins
    ["New Venture Creation","new-venture-creation","images/course-new-venture-creation-v6.jpg","0% 50%"],
    ["Engineering Candidacy Programme","engineering-candidacy","images/course-engineering-candidacy-v6.jpg","0% 50%"],
    ["AI & Software Development","ai-software-development","images/course-ai-software-development-v5.jpg","0% 50%"],
    ["Procurement Skills","procurement","images/course-procurement-v6.jpg","0% 50%"],
    ["AI Fundamentals for the Workplace","ai-fundamentals","images/course-ai-fundamentals-v7.jpg","0% 50%"],
    ["AI Tools for Productivity","ai-tools-productivity","images/course-ai-tools-productivity-v7.jpg","0% 50%"],
    ["Responsible & Ethical AI Use","responsible-ai","images/course-responsible-ai-v7.jpg","0% 50%"],
    ["AI for Leaders & Managers","ai-leaders","images/course-ai-leaders-v7.jpg","0% 50%"],
    ["Deploying TinyML","deploying-tinyml","images/course-deploying-tinyml-v5.jpg","0% 50%"],
    ["Fundamentals of TinyML","fundamentals-tinyml","images/course-fundamentals-tinyml-v5.jpg","0% 50%"],
    ["AI Strategy for Business Leaders","ai-strategy","images/course-ai-strategy-v5.jpg","0% 50%"],
    ["AI in Medicine: Foundations","ai-medicine-foundations","images/course-ai-medicine-foundations-v7.jpg","0% 50%"],
    ["AI Ethics in Business","ai-ethics-business","images/course-ai-ethics-business-v5.jpg","0% 50%"],
    ["AI in Action: Organizational Strategy","ai-in-action","images/course-ai-in-action-v5.jpg","0% 50%"],
    ["Cybersecurity","cybersecurity","images/course-cybersecurity-v7.jpg","0% 50%"],
    ["AI in Medicine: Natural Language","ai-medicine-nlp","images/course-ai-medicine-nlp-v6.jpg","0% 50%"],
    ["Computer Science for Lawyers","cs-for-lawyers","images/course-cs-for-lawyers-v5.jpg","0% 50%"],
    ["AI Essentials for Business","ai-essentials-business","images/course-ai-essentials-business-v5.jpg","0% 50%"],
    ["Agentic AI Foundations","agentic-ai","images/course-agentic-ai-v5.jpg","0% 50%"],
    ["Competing in the Age of AI","competing-age-ai","images/course-competing-age-ai-v5.jpg","0% 50%"],
    ["Leadership in Emerging Technology","leadership-emerging-tech","images/course-leadership-emerging-tech-v6.jpg","0% 50%"],
    ["AI in Medicine: Biomedical Signal","ai-medicine-signal","images/course-ai-medicine-signal-v6.jpg","0% 50%"]
  ];
  // An id with a slash is a photo of our own under images/; anything else is an Unsplash id.
  // The optional 4th item is background-position: the card is a wide 2:1 crop, so a photo with a person
  // in it is anchored near the top or the face gets cropped out. backgroundSize is set here because the
  // card's inline "background:linear-gradient(...)" shorthand resets it to auto, which shows the photo at native size.
  var img=function(id){return id.indexOf("/")>-1?id:"https://images.unsplash.com/photo-"+id+"?auto=format&fit=crop&w=720&q=70";};
  var ARROW=' <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" style="width:12px;height:12px;vertical-align:-1px;color:var(--accent)"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
  document.querySelectorAll('.ccard').forEach(function(card){
    if(card.dataset.href) return;   // external course — courses-index.js links it out
    if(card.dataset.locked) return; // locked by locks.js — no link, no photo, no arrow
    var h=card.querySelector('h4'); if(!h) return;
    var t=h.textContent.trim(), hit=null;
    for(var i=0;i<CARDS.length;i++){ if(t.indexOf(CARDS[i][0])>-1){ hit=CARDS[i]; break; } }
    if(!hit) return;
    var slug=hit[1], photo=hit[2], pos=hit[3]||"center", href="course?c="+slug;
    var inner=card.querySelector('.ccard-img-inner'), imgWrap=card.querySelector('.ccard-img');
    if(inner&&imgWrap){ var pre=new Image(); pre.onload=(function(inner,imgWrap,photo,pos){return function(){inner.style.backgroundSize="cover";inner.style.backgroundRepeat="no-repeat";inner.style.backgroundPosition=pos;inner.style.backgroundImage="url('"+img(photo)+"')";inner.style.backgroundColor="#15131a";imgWrap.classList.add('has-photo');};})(inner,imgWrap,photo,pos); pre.src=img(photo); }
    if(!h.querySelector('a')) h.innerHTML='<a href="'+href+'" style="color:inherit">'+h.innerHTML+'</a>';
    card.style.cursor='pointer';
    card.addEventListener('click',function(e){ if(e.target.closest('a,button'))return; location.href=href; });
    var av=card.querySelector('.ccard-foot .avail'); if(av&&!av.querySelector('svg')) av.insertAdjacentHTML('beforeend',ARROW);
  });
})();
