<x-layouts.app title="Chart editor" :tabs="false">
    <div id="edPhone">
        <div class="scroll edScroll" style="padding-top:calc(66px + env(safe-area-inset-top));padding-bottom:410px">
            <div style="padding:14px 20px 4px">
                <div class="seg">
                    <button type="button" class="on">Visual</button>
                    <button type="button" data-toast="The ChordPro view comes later (it is not in the mockup)">ChordPro</button>
                </div>
            </div>
            <div class="edl edList"></div>
        </div>

        <div class="chrome glass">
            <div class="nav">
                <a href="{{ route('songs.show', $slug) }}" class="txtbtn">Cancel</a>
                <div class="tt"><b>Edit chart</b><span>{{ $song['title'] }} · {{ $song['key'] }}</span></div>
                <button type="button" class="pill acc" style="height:34px" id="edDone">Done</button>
            </div>
        </div>

        <div class="edSheetSlot"></div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const root = document.getElementById('edPhone');
            const ed = ChordEditor.makeEditor(root, { sections: true, onSave: () => {} });
            ed.load(@json($lines), @json($marks));

            // Show a stack on the first "grace" so the stacking is visible straight away.
            const L = ed.EL[0], gi = L.text.indexOf('grace');
            if (gi >= 0) { L.ch[gi] = ['G', 'Am', 'Bm']; ed.sel = { l: 0, i: gi }; ed.render(); }

            document.getElementById('edDone').addEventListener('click', () => {
                ed.save();
                window.toast('Chart edits are not saved yet (scaffold)');
                setTimeout(() => { location.href = @json(route('songs.show', $slug)); }, 900);
            });
        });
    </script>
</x-layouts.app>
