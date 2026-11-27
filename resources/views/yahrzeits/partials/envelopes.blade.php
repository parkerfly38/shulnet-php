<style>
    .envelope-page { display: none; }
    @media print {
        body.printing-envelopes .letter-page { display: none; }
        body.printing-envelopes .envelope-page {
            display: block;
            position: relative;
            box-sizing: border-box;
            overflow: hidden;
            break-after: page;
            page-break-after: always;
            font: 12pt Arial, sans-serif;
        }
        body.printing-envelopes .envelope-page:last-of-type {
            break-after: auto;
            page-break-after: auto;
        }
        .envelope-return-address {
            position: absolute;
            top: 0.3in;
            left: 0.35in;
            width: 40%;
            font-size: 9pt;
            white-space: pre-line;
        }
        .envelope-recipient {
            position: absolute;
            top: 43%;
            left: 45%;
            width: 50%;
            line-height: 1.3;
        }
    }
</style>

@foreach ($envelopeRecipients as $member)
    <section class="envelope-page">
        <div class="envelope-return-address"></div>
        <div class="envelope-recipient">
            <div>{{ trim($member->first_name.' '.$member->last_name) }}</div>
            @if ($member->address_line_1)<div>{{ $member->address_line_1 }}</div>@endif
            @if ($member->address_line_2)<div>{{ $member->address_line_2 }}</div>@endif
            @if ($letterService->formatCityStateZip($member))<div>{{ $letterService->formatCityStateZip($member) }}</div>@endif
            @if ($member->country)<div>{{ $member->country }}</div>@endif
        </div>
    </section>
@endforeach

<script>
    (() => {
        const sizes = {
            number10: ['9.5in', '4.125in'],
            dl: ['220mm', '110mm'],
            c5: ['229mm', '162mm'],
        };
        const button = document.getElementById('print-envelopes');
        const pageStyle = document.createElement('style');
        document.body.appendChild(pageStyle);

        const reset = () => {
            document.body.classList.remove('printing-envelopes');
            pageStyle.textContent = '';
        };

        window.addEventListener('afterprint', reset);
        button.addEventListener('click', () => {
            const [width, height] = sizes[document.getElementById('envelope-size').value];
            const returnAddress = document.getElementById('return-address').value;
            document.querySelectorAll('.envelope-return-address').forEach(element => {
                element.textContent = returnAddress;
            });
            pageStyle.textContent = `@page { size: ${width} ${height}; margin: 0; }
                @media print { .envelope-page { width: ${width}; height: ${height}; } }`;
            document.body.classList.add('printing-envelopes');
            window.print();
        });
    })();
</script>
