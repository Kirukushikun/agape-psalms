<x-layouts.app title="Chart editor" :tabs="false">
    <div id="edPhone" data-watch="{{ \App\Support\Revisions::attr(['song:'.$song->id]) }}" data-watch-home="{{ route('library') }}" data-watch-editing>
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
                <div class="tt"><b>Edit chart</b><span>{{ $song->title }} · {{ $song->key }}</span></div>
                <button type="button" class="pill acc" style="height:34px" id="edDone">Done</button>
            </div>
        </div>

        <div class="edSheetSlot"></div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', async () => {
            const ChordEditor = await window.loadChordEditor();
            const root = document.getElementById('edPhone');
            let pending = Promise.resolve(true);
            const send = (lines, marks) => fetch(@json(route('songs.chart.update', $slug)), {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify({ lines, marks: marks.map(m => ({ type: m.type, at: m.at })) }),
            }).then(r => { if (!r.ok) throw new Error(r.status); return true })
              .catch(() => { window.toast('Could not save. Check your connection and try again.'); return false });
            const ed = ChordEditor.makeEditor(root, { sections: true, onSave: (lines, marks) => { pending = send(lines, marks) } });
            ed.load(@json($lines), @json($marks));
            window.editorDirty = () => ed.isDirty();   // the "changed by someone else" banner asks before throwing edits away

            document.getElementById('edDone').addEventListener('click', async () => {
                if (ed.isDirty()) ed.save();
                if (await pending) location.href = @json(route('songs.show', $slug));
            });
        });
    </script>
</x-layouts.app>
