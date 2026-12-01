/* shared/panel-defaults.js – výchozí bloky panelů Áčko a Extra touch (sdílí panely i administrace) */
(function(){
  var TT='https://teampiq.digiday.cz/cichnova-fydxp/uploads/media/';
  var IM=['c65362959dd4acbd08192a20d4fdfbb5.png','a91879eb8adb74fb38c851453e943f7b.png','ff9436e2b587f3cf83d9c665409440e4.png','f3cdf6d81b3c41fc9ab8fea63de86802.png','a37b80270c35918c9e3ccc3ffbcb1c4b.jpg','d000a5ba356da9641c135a2bf72b8322.png','6ba24f125b5eef4d4334c8901a03c5d7.png'];
  window.PANEL_TYPES={
    welcome:{ic:'fa-house',t:'Úvod',em:'🏠'},
    weather:{ic:'fa-cloud-sun',t:'Počasí',em:'⛅'},
    contact:{ic:'fa-address-book',t:'Kontakt',em:'📞'},
    poster:{ic:'fa-image',t:'Plakát',em:'🖼'},
    stack:{ic:'fa-layer-group',t:'Plakáty nad sebou',em:'🗂'},
    text:{ic:'fa-align-left',t:'Text',em:'📝'}
  };
  window.PANEL_CONTACT='Adresa|Čichnova 982/23, 624 00 Brno\nTelefon|+420 541 123 222\nE-mail|info@cichnovabrno.cz\nWeb|www.cichnovabrno.cz\nŠkolní redakce|redakce@cichnovabrno.cz';
  window.PANEL_ICONS=['fa-location-dot','fa-phone','fa-envelope','fa-globe','fa-newspaper','fa-circle-info'];
  window.PANEL_FRAME={logo:'/logo.jpg',foot:'Čichnova 982/23, 624 00 Brno · +420 541 123 222 · www.cichnovabrno.cz'};
  window.PANEL_DEFAULT=function(){
    var b=[
      {id:'welcome',type:'welcome',name:'Vítejte',on:true,dur:12},
      {id:'wx',type:'weather',name:'Počasí',on:true,dur:14},
      {id:'contact',type:'contact',name:'Kontakt',on:true,dur:14}
    ];
    IM.forEach(function(f,i){
      if(i===5)b.push({id:'img67',type:'stack',name:'Plakáty 6 + 7',urls:[TT+IM[5],TT+IM[6]],on:true,dur:15});
      else if(i!==6)b.push({id:'img'+(i+1),type:'poster',name:'Plakát '+(i+1),url:TT+f,on:true,dur:15});
    });
    return {blocks:b,frame:{logo:window.PANEL_FRAME.logo,foot:window.PANEL_FRAME.foot}};
  };
})();
