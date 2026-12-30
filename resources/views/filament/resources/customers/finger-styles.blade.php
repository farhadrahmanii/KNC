<style>
    .customer-fingers { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
    @media (min-width: 768px) { .customer-fingers { grid-template-columns: repeat(5, minmax(0, 1fr)); } }

    .customer-fingers-progress-text { display: flex; justify-content: space-between; margin-bottom: .375rem; font-size: .875rem; font-weight: 600; }
    .customer-fingers-bar { height: .5rem; border-radius: 9999px; background: rgba(var(--gray-500), .2); overflow: hidden; }
    .customer-fingers-bar span { display: block; height: 100%; border-radius: inherit; background: rgb(var(--primary-500)); transition: width .3s; }
    .customer-fingers-progress.complete .customer-fingers-bar span { background: rgb(var(--success-500)); }

    .customer-finger-steps { display: grid; gap: .5rem; }
    @media (min-width: 768px) { .customer-finger-steps { grid-template-columns: repeat(3, minmax(0, 1fr)); } }

    .customer-finger-steps li {
        display: flex;
        align-items: center;
        gap: .75rem;
        padding: .625rem .75rem;
        border: 1px solid rgba(var(--gray-500), .25);
        border-radius: .75rem;
    }

    .customer-finger-step-number {
        display: grid;
        place-items: center;
        flex: none;
        width: 2rem;
        height: 2rem;
        border-radius: 9999px;
        background: rgba(var(--gray-500), .15);
        font-weight: 700;
    }

    .customer-finger-step-text { display: grid; font-size: .875rem; }
    .customer-finger-step-text small { color: rgba(var(--gray-500), 1); }
    .customer-finger-steps li.current { border-color: rgb(var(--primary-500)); background: rgba(var(--primary-500), .08); }
    .customer-finger-steps li.current .customer-finger-step-number { background: rgb(var(--primary-500)); color: #fff; }
    .customer-finger-steps li.done { border-color: rgba(var(--success-500), .6); }
    .customer-finger-steps li.done .customer-finger-step-number { background: rgb(var(--success-500)); color: #fff; }

    .customer-finger-start { display: grid; justify-items: start; gap: .5rem; }
    .customer-hands { display: grid; gap: 1rem; }
    .customer-hand { display: grid; gap: .5rem; }
    .customer-hand-name { display: flex; align-items: center; gap: .5rem; font-weight: 700; }
    .customer-hand-name small { font-weight: 400; color: rgba(var(--gray-500), 1); }

    .customer-finger {
        display: flex;
        flex-direction: column;
        gap: .5rem;
        padding: .75rem;
        border: 1px solid rgba(var(--gray-500), .25);
        border-radius: .75rem;
        text-align: center;
    }

    .customer-finger.enrolled { border-color: rgba(var(--success-500), .6); }
    .customer-finger.missing { border-color: rgba(var(--warning-500), .6); }
    .customer-finger.active { border-color: rgb(var(--primary-500)); box-shadow: 0 0 0 2px rgba(var(--primary-500), .35); }
    .customer-finger-name { font-size: .875rem; font-weight: 600; }

    .customer-finger-picture {
        display: grid;
        place-items: center;
        height: 9rem;
        border-radius: .5rem;
        background: rgba(var(--gray-500), .08);
        color: rgba(var(--gray-500), .8);
        font-size: .875rem;
        overflow: hidden;
    }

    .customer-finger-picture img { max-width: 100%; max-height: 9rem; object-fit: contain; background: #fff; }
    .customer-finger-picture svg { width: 3rem; height: 3rem; opacity: .5; }
    .customer-finger-actions { display: flex; justify-content: center; flex-wrap: wrap; gap: .5rem; }
</style>
