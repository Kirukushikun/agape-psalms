<x-layouts.app title="Chart editor" :tabs="false">
    <div id="edPhone" data-watch="{{ \App\Support\Revisions::attr(['song:'.$song->id]) }}" data-watch-home="{{ route('library') }}" data-watch-editing>
        <div class="scroll edScroll" style="padding-top:calc(66px + env(safe-area-inset-top));padding-bottom:410px">
            <div style="padding:14px 20px 4px">
                <div class="seg" role="tablist">
                    <button type="button" role="tab" class="on" data-tab="chords">Chords</button>
                    <button type="button" role="tab" data-tab="lyrics">Lyrics</button>
                </div>
            </div>
            <div class="edl edList"></div>
            <div class="edl lxList" hidden></div>
        </div>
        <div class="lxBanner" role="status"></div>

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

            // the lyrics view: the same chart, the words editable, the chords following them
            const cancel = root.querySelector('.chrome .txtbtn');
            const ly = (await window.loadLyricsEditor()).makeLyricsEditor(root, {
                onChange: (d) => { if (d) cancel.dataset.confirm = 'Throw away your changes?'; else delete cancel.dataset.confirm; },
            });
            let tab = 'chords';
            const sweep = () => { const o = ly.lines(); ly.clean(); return o; };
            const show = (t) => {
                if (t === tab) return;
                if (t === 'lyrics') {
                    if (ed.isDirty()) ed.save();
                    ly.load(ed.EL.map(ChordEditor.fromEL), ed.MK);
                } else if (ly.isDirty()) {
                    const o = sweep();
                    pending = send(o.lines, o.marks);
                    ed.load(o.lines, o.marks);
                }
                tab = t;
                root.classList.toggle('ly', t === 'lyrics');
                root.querySelector('.edList').hidden = t === 'lyrics';
                root.querySelector('.lxList').hidden = t !== 'lyrics';
                root.querySelectorAll('[data-tab]').forEach((b) => b.classList.toggle('on', b.dataset.tab === t));
                root.querySelector('.edScroll').scrollTo({ top: 0 });
            };
            root.querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('click', () => show(b.dataset.tab)));
            window.editorDirty = () => (tab === 'lyrics' ? ly.isDirty() : ed.isDirty());   // the "changed by someone else" banner asks before throwing edits away

            document.getElementById('edDone').addEventListener('click', async () => {
                if (tab === 'lyrics' && ly.isDirty()) { const o = sweep(); pending = send(o.lines, o.marks); }
                else if (tab === 'chords' && ed.isDirty()) ed.save();
                if (await pending) location.href = @json(route('songs.show', $slug));
            });
        });
    </script>
</x-layouts.app>
