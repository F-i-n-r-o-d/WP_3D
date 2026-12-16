{{-- Import map for three.js (vendored in public/vendor). Every page whose JS imports "three" includes this. --}}
<script type="importmap">
    { "imports": {
        "three": "{{ asset('vendor/three/build/three.module.min.js') }}",
        "three/addons/": "{{ asset('vendor/three/examples/jsm') }}/"
    } }
</script>
