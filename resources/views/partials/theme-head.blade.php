{{-- Applies the saved light / dark theme (default light) and the folded menu before the page paints. --}}
<script>try{var d=document.documentElement;d.setAttribute('data-theme',localStorage.getItem('zpTheme')==='dark'?'dark':'light');if(localStorage.getItem('rqSidebar')==='mini')d.classList.add('sidebar-collapsed');}catch(e){document.documentElement.setAttribute('data-theme','light');}</script>
