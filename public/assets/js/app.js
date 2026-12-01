(function () {
  var burger = document.getElementById('ptBurger');
  var nav = document.getElementById('ptNav');
  if (burger && nav) {
    burger.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }
})();
