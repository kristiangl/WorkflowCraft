{{-- Shows a document written for DomPDF as A4 sheets in the browser, scaled to fit the window. --}}
@php($fonts = ['DejaVu Sans' => '"DejaVu Sans", Verdana, Arial, sans-serif', 'DejaVu Serif' => '"DejaVu Serif", Georgia, serif',
    'Helvetica' => 'Helvetica, Arial, sans-serif', 'Times-Roman' => '"Times New Roman", Times, serif', 'DejaVu Sans Mono' => '"DejaVu Sans Mono", Menlo, Consolas, monospace'])
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
html { background: #e4e8ec; }
body { margin: 0; padding: 16px 0 24px; font-family: {!! $fonts[$font] ?? $fonts['DejaVu Sans'] !!}; }
.sheet { position: relative; box-sizing: border-box; width: 210mm; min-height: 297mm; margin: 0 auto 16px; padding: {{ implode(' ', $margins) }};
    background: #fff; box-shadow: 0 1px 3px #0000002e, 0 6px 18px #00000014; overflow: hidden; }
.page-break { display: none; }
</style>
<script>
// Scale the A4 sheets down to the width of the preview pane.
addEventListener('DOMContentLoaded', () => {
    const fit = () => {
        const sheet = document.querySelector('.sheet');
        if (!sheet) return;
        document.body.style.zoom = '';
        const scale = Math.min(1, (document.documentElement.clientWidth - 24) / sheet.offsetWidth);
        document.body.style.zoom = String(scale);
    };
    fit();
    addEventListener('resize', fit);
});
</script>
